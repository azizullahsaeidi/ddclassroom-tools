<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\SubGrade;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentClassPromotionService
{
    public function students(int $classId, int $examYear, bool $lock = false)
    {
        $enrolledStudents = Enrollment::where('sub_grade_id', $classId)
            ->where('year', $examYear)
            ->select('student_id');

        $query = Student::with('subGrade:id,full_name')->whereIn('id', $enrolledStudents)->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        $students = $query->get(['id', 'id_number', 'name', 'last_name', 'fa_name', 'fa_last_name', 'sub_grade_id', 'is_active']);
        $results = StudentResult::where('sub_grade_id', $classId)->where('year', $examYear)
            ->whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id');

        $studentList = collect();

        foreach ($students as $student) {
            $result = $results->get($student->id);
            $reason = null;
            if ($student->sub_grade_id && $student->sub_grade_id != $classId) {
                $reason = 'Already assigned to another class: '.($student->subGrade?->full_name ?: 'Class #'.$student->sub_grade_id);
            } elseif (! $student->is_active) {
                $reason = 'Student is inactive';
            } elseif (! $result || ! $result->result_name) {
                $reason = 'No final result for this class and exam year';
            } elseif ($result->result_name !== 'کامیاب') {
                $reason = 'Exams not passed';
            }

            $studentList->push([
                'id' => $student->id,
                'id_number' => $student->id_number ?: $student->id,
                'name' => trim(($student->fa_name ?: $student->name).' '.($student->fa_last_name ?: $student->last_name)),
                'membership' => 'Enrolled in '.$examYear,
                'result' => $result?->result_name ?: 'Not available',
                'eligible' => $reason === null,
                'reason' => $reason ?: 'Ready to promote',
            ]);
        }

        return $studentList;
    }

    public function promote(array $data, int $userId): int
    {
        return DB::transaction(function () use ($data, $userId) {
            $classes = SubGrade::with('grade')->whereIn('id', [$data['from_sub_grade_id'], $data['to_sub_grade_id']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $classes->get($data['from_sub_grade_id']);
            $destination = $classes->get($data['to_sub_grade_id']);

            if (! $source || ! $destination || ! $source->is_active || ! $destination->is_active) {
                throw ValidationException::withMessages(['to_sub_grade_id' => 'Select active source and destination classes.']);
            }
            if (! $source->country_id || ! $destination->country_id || $destination->country_id != $source->country_id) {
                throw ValidationException::withMessages([
                    'to_sub_grade_id' => 'The new class must belong to the same country as the previous class.',
                ]);
            }
            if ($destination->grade->number <= $source->grade->number) {
                throw ValidationException::withMessages(['to_sub_grade_id' => 'The new class must have a higher grade than the previous class.']);
            }
            $hasEnrollments = Enrollment::where('sub_grade_id', $destination->id)
                ->where('year', $data['year'])
                ->exists();

            if ($hasEnrollments) {
                throw ValidationException::withMessages([
                    'to_sub_grade_id' => 'The new class already has students enrolled for the selected year.',
                ]);
            }

            $students = $this->students($source->id, $data['exam_year'], true)->where('eligible', true);
            if ($students->isEmpty()) {
                throw ValidationException::withMessages(['from_sub_grade_id' => 'No students have a passing final result and are eligible for promotion.']);
            }

            foreach ($students as $student) {
                Enrollment::create([
                    'student_id' => $student['id'],
                    'sub_grade_id' => $destination->id,
                    'year' => $data['year'],
                    'user_id' => $userId,
                ]);
                Student::where('id', $student['id'])->update(['sub_grade_id' => $destination->id]);
            }

            return $students->count();
        });
    }
}
