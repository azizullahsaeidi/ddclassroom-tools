<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Student;
use App\Models\SubGrade;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentClassTransferService
{
    public function transfer(array $data, int $userId): void
    {
        DB::transaction(function () use ($data, $userId) {
            $classes = SubGrade::whereIn('id', [$data['from_sub_grade_id'], $data['to_sub_grade_id']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $student = Student::where('id', $data['student_id'])->lockForUpdate()->firstOrFail();
            $source = $classes->get($data['from_sub_grade_id']);
            $destination = $classes->get($data['to_sub_grade_id']);

            if (! $source || $student->sub_grade_id != $source->id) {
                throw ValidationException::withMessages(['student_id' => 'The student’s class has changed. Reload their details before transferring.']);
            }
            if (! $student->is_active) {
                throw ValidationException::withMessages(['student_id' => 'This student is inactive. Activate the student before transferring.']);
            }
            if (! $destination || ! $destination->is_active || $source->id == $destination->id) {
                throw ValidationException::withMessages(['to_sub_grade_id' => 'Select a different active class.']);
            }
            if (! $source->country_id || $destination->country_id != $source->country_id) {
                throw ValidationException::withMessages(['to_sub_grade_id' => 'Select a class in the same country.']);
            }

            Enrollment::where('student_id', $student->id)->where('year', $data['year'])
                ->where('sub_grade_id', '!=', $destination->id)->update(['is_active' => false]);

            $enrollment = Enrollment::firstOrNew([
                'student_id' => $student->id,
                'sub_grade_id' => $destination->id,
                'year' => $data['year'],
            ]);
            $note = now()->format('Y-m-d H:i')." — From class #{$source->id}, user #{$userId}: ".$data['reason'];
            $enrollment->note = $enrollment->note ? $enrollment->note."\n".$note : $note;
            if (mb_strlen($enrollment->note) > 255) {
                throw ValidationException::withMessages(['reason' => 'The existing enrollment note and transfer reason exceed 255 characters. Please shorten the reason.']);
            }
            $enrollment->is_active = true;
            $enrollment->user_id = $userId;
            $enrollment->save();
            $student->update(['sub_grade_id' => $destination->id]);
        });
    }
}
