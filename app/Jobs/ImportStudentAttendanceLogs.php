<?php

namespace App\Jobs;

use App\Imports\StudentAttendanceLogImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ImportStudentAttendanceLogs implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public string $path, public array $options, public int $userId, public string $importId, ?string $queueName = null)
    {
        $this->onConnection('attendance-imports');
        $this->onQueue($queueName ?? 'attendance-imports');
    }

    public function handle(): void
    {
        $this->status('processing');
        Excel::queueImport(
            new StudentAttendanceLogImport($this->options, $this->userId, $this->importId, $this->path, $this->queue),
            $this->path,
            'local'
        )->allOnConnection('attendance-imports')->allOnQueue($this->queue);
    }

    public function failed(?Throwable $exception): void
    {
        $this->status('failed');
        Storage::disk('local')->delete($this->path);
    }

    public function status(string $status): void
    {
        Cache::put('attendance-import:'.$this->userId.':'.$this->importId, $status, now()->addDays(7));
    }
}
