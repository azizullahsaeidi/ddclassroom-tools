<?php

namespace App\Imports;

use App\Models\AttendanceLog;
use App\Models\AttendanceMissingEmail;
use App\Models\Student;
use App\Models\Subject;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\RemembersChunkOffset;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Events\AfterChunk;
use Maatwebsite\Excel\Events\AfterImport;
use Maatwebsite\Excel\Events\BeforeImport;
use Maatwebsite\Excel\Events\BeforeSheet;
use Maatwebsite\Excel\Events\ImportFailed;
use Maatwebsite\Excel\Imports\HeadingRowExtractor;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class StudentAttendanceLogImport implements ShouldQueue, ToModel, WithBatchInserts, WithChunkReading, WithEvents, WithHeadingRow
{
    use RemembersChunkOffset;

    private array $students = [];

    private array $missingStudents = [];

    private array $subjects = [];

    public string $connection = 'attendance-imports';

    public string $queue = 'attendance-imports';

    public int $timeout = 300;

    public int $tries = 1;

    private int $processed = 0;

    private int $imported = 0;

    public function __construct(private array $options, private int $userId, private string $importId, private string $path, ?string $queueName = null)
    {
        $this->queue = $queueName ?? 'attendance-imports';
    }

    private function key(): string
    {
        return 'attendance-import:'.$this->userId.':'.$this->importId;
    }

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => [$this, 'starting'],
            BeforeSheet::class => [$this, 'loadStudents'],
            AfterChunk::class => [$this, 'chunkCompleted'],
            AfterImport::class => [$this, 'completed'],
            ImportFailed::class => [$this, 'importFailed'],
        ];
    }

    public function loadStudents(BeforeSheet $event): void
    {
        $sheet = $event->getSheet()->getDelegate();
        $column = array_search('username', HeadingRowExtractor::extract($sheet, $this), true);
        if ($column === false) {
            return;
        }
        $column = Coordinate::stringFromColumnIndex($column + 1);
        $start = $this->getChunkOffset() ?? 2;
        $end = min($start + $this->chunkSize() - 1, $sheet->getHighestRow());
        if ($end < $start) {
            return;
        }
        $usernames = array_unique(array_filter(array_column(
            $sheet->rangeToArray($column.$start.':'.$column.$end, null, false, false), 0
        ), fn ($username) => $username !== null && $username !== '' && $username !== 'NULL'));
        foreach (array_chunk($usernames, 500) as $group) {
            foreach (Student::whereIn('username', $group)->get(['id', 'username', 'sub_grade_id']) as $student) {
                $this->students[$student->username] = $student;
            }
        }
    }

    public function starting(BeforeImport $event): void
    {
        $total = array_sum(array_map(fn ($rows) => max(0, $rows - 1), $event->getReader()->getTotalRows()));
        Cache::put($this->key().':progress', ['total' => $total, 'processed' => 0, 'imported' => 0, 'skipped' => 0], now()->addDays(7));
    }

    public function chunkCompleted(AfterChunk $event): void
    {
        // Publish only after this batch's database transaction commits.
        $processed = $this->processed;
        $imported = $this->imported;
        DB::afterCommit(function () use ($processed, $imported) {
            $progress = Cache::get($this->key().':progress');
            $progress['processed'] += $processed;
            $progress['imported'] += $imported;
            $progress['skipped'] += $processed - $imported;
            Cache::put($this->key().':progress', $progress, now()->addDays(7));
        });
    }

    public function completed(AfterImport $event): void
    {
        Cache::put($this->key(), 'completed', now()->addDays(7));
        Storage::disk('local')->delete($this->path);
    }

    public function importFailed(ImportFailed $event): void
    {
        Cache::put($this->key(), 'failed', now()->addDays(7));
        Storage::disk('local')->delete($this->path);
    }

    public function model(array $row)
    {
        $this->processed++;

        if (isset($row['email']) && isset($row['username']) && isset($row['status']) && isset($row['date']) && isset($row['course_name'])) {
            $username = $row['username'];
            $email = $row['username'];
            if ($username == 'NULL' || $username == null) {
                return null;
            }
            if (! array_key_exists($username, $this->students)) {
                $this->students[$username] = Student::whereUsername($username)->first(['id', 'sub_grade_id']);
            }
            $student = $this->students[$username];

            if (! $student) {
                if (! isset($this->missingStudents[$username])) {
                    AttendanceMissingEmail::updateOrCreate(['email' => $email], ['created_at' => now()]);
                    $this->missingStudents[$username] = true;
                }

                return null;
            }

            if (($this->options['location'] ?? null) == 'ddc') {
                $from = 0;
                $to = 3;
            } elseif (($this->options['location'] ?? null) == 'dlc') {
                $from = 4;
                $to = 4;
            } elseif (($this->options['location'] ?? null) == 'arsa') {
                $from = 5;
                $to = 4;
            }

            $subject = isset($row['course_name']) ? $row['course_name'] : null;
            $prefix = substr($subject, $from, $to);
            if (! array_key_exists($prefix, $this->subjects)) {
                $this->subjects[$prefix] = Subject::where('en_name', 'like', $prefix.'%')->value('id');
            }
            $subjectId = $this->subjects[$prefix];

            if ($subjectId) {
                if (($this->options['sub_grade_id'] ?? null)) {
                    if (($this->options['sub_grade_id'] ?? null) != $student->sub_grade_id) {
                        return null;
                    }
                }
                $createdAt = now();
                if (isset($row['date'])) {
                    $dateValue = $row['date'];
                    if (is_numeric($dateValue)) {
                        $dateTime = Carbon::instance(Date::excelToDateTimeObject($dateValue));
                        $createdAt = $dateTime->format('Y-m-d H:i:s');
                    } else {
                        try {
                            $dateTime = Carbon::parse($dateValue);
                            $createdAt = $dateTime->format('Y-m-d H:i:s');
                        } catch (\Exception $e) {
                        }
                    }
                }

                $this->imported++;

                return new AttendanceLog([
                    'year' => ($this->options['year'] ?? null),
                    'student_id' => $student->id,
                    'month_id' => ($this->options['month_id'] ?? null),
                    'subject_id' => $subjectId,
                    'sub_grade_id' => $student->sub_grade_id,
                    'status' => $row['status'],
                    'first_term' => ($this->options['term'] ?? null) == 1,
                    'user_id' => $this->userId,
                    'date' => $createdAt,
                ]);
            } else {
                info("Subject id is not found for $email, $subject");
            }
        }

        return null;
    }

    public function batchSize(): int
    {
        return 500;
    }

    public function chunkSize(): int
    {
        return 5000;
    }
}
