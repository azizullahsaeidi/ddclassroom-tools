<?php

namespace App\Imports;

use App\Models\Score;
use App\Models\Student;
use App\Models\StudentResult;
use App\Traits\CalculateStudentResultTrait;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class StudentScoreImport implements ToModel, WithHeadingRow
{
    use CalculateStudentResultTrait;

    public function model(array $row)
    {
        if (isset($row['moodle_id'])) {

            $moodleId = $row['moodle_id'];
            if ($moodleId == 'NULL' || $moodleId == null) {
                return [];
            }
            $student = Student::whereIdNumber($moodleId)->first();
            if (! $student) {
                info("This student is not exist:id $moodleId");

                return [];
            }

            $where = [
                'year' => request()->year,
                'student_id' => $student->id,
                'subject_id' => request()->subject_id,
                'sub_grade_id' => $student->sub_grade_id,
            ];

            if (Score::where($where)->doesntExist()) {
                for ($i = 1; $i < 4; $i++) {
                    $score = Score::create([
                        'year' => request()->year,
                        'student_id' => $student->id,
                        'subject_id' => request()->subject_id,
                        'sub_grade_id' => $student->sub_grade_id,
                        'type' => $i,
                    ]);
                }
            }

            $minAmount = 16;
            $type = 1;
            if ($row['exam'] == 'final') {
                $minAmount = 24;
                $type = 2;
            }
            Score::where($where)->where('type', $type)->update([
                'written' => $row['written'],
                'verbal' => $row['verbal'],
                'attendance' => isset($row['attendance']) ? $row['attendance'] : 0,
                'activity' => $row['activity'],
                'homework' => $row['homework'],
                'evaluation' => isset($row['evaluation']) ? $row['evaluation'] : 0,
                'total' => $row['total'],
                'is_passed' => $row['total'] >= $minAmount ? true : false,
            ]);

            $score = Score::where($where)->where('type', $type)->first();

            $otherScore = Score::where($where)->where('type', $type == 1 ? 2 : 1)->first();
            $finalScore = Score::where($where)->where('type', 3)->first();
            $finalScore->update([
                'written' => (float) $otherScore->written + $row['written'],
                'verbal' => (float) $otherScore->verbal + $row['verbal'],
                'attendance' => (float) $otherScore->attendance + (isset($row['attendance']) ? $row['attendance'] : 0),
                'activity' => (float) $otherScore->activity + $row['activity'],
                'homework' => (float) $otherScore->homework + $row['homework'],
                'evaluation' => (float) $otherScore->evaluation + ($row['evaluation'] ?? 0),
                'total' => (float) $otherScore->total + $row['total'],
                'is_passed' => (float) $otherScore->total + $row['total'] >= 40 ? true : false,
            ]);

            $studentResult = StudentResult::firstOrNew([
                'year' => request()->year,
                'student_id' => $student->id,
                'sub_grade_id' => $student->sub_grade_id,
            ]);
            $studentResult->user_id = auth()->id();
            $studentResult->teacher_id = auth()->id();
            $this->calculateStudentResult($score->subGrade->grade, $studentResult);
            $studentResult->save();
        }
    }
}
