<?php

namespace App\Http\Controllers;

use App\Http\Requests\StudentClassTransfer\StudentClassTransferRequest;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentResult;
use App\Models\SubGrade;
use App\Models\Year;
use App\Services\StudentClassTransferService;
use Illuminate\Http\Request;

class StudentClassTransferController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'student_id' => ['nullable', 'integer', 'exists:students,id'],
        ]);
        $search = trim($request->search ?? '');
        $matches = [];
        if ($search !== '') {
            $matches = Student::with('subGrade:id,full_name')
                ->where(function ($query) use ($search) {
                    $query->where('id_number', $search)->orWhere('email', $search);
                })->get(['id', 'id_number', 'email', 'name', 'last_name', 'fa_name', 'fa_last_name', 'sub_grade_id']);
        }

        $student = null;
        $enrollments = [];
        $results = [];
        $classes = [];
        if ($request->student_id) {
            $student = Student::with(['subGrade.grade', 'subGrade.country'])->findOrFail($request->student_id);
            $enrollments = Enrollment::where('student_id', $student->id)
                ->leftJoin('sub_grades', 'sub_grades.id', '=', 'enrollments.sub_grade_id')
                ->orderByDesc('year')
                ->orderByDesc('enrollments.id')
                ->get(['enrollments.year', 'enrollments.is_active', 'enrollments.note', 'sub_grades.full_name']);
            $results = StudentResult::where('student_id', $student->id)
                ->leftJoin('sub_grades', 'sub_grades.id', '=', 'student_results.sub_grade_id')
                ->orderByDesc('year')
                ->get(['student_results.year', 'student_results.result_name', 'student_results.percentage', 'sub_grades.full_name']);
            if ($student->subGrade?->country_id) {
                $classes = SubGrade::whereIsActive(true)
                    ->where('country_id', $student->subGrade->country_id)
                    ->where('id', '!=', $student->sub_grade_id)
                    ->with('grade:id,number')
                    ->orderBy('grade_id')
                    ->get(['id', 'grade_id', 'full_name']);
            }
            // Only send fields needed on this page.
            $student = $student->only(['id', 'id_number', 'email', 'name', 'last_name', 'fa_name', 'fa_last_name', 'is_active', 'sub_grade_id']) + ['current_class' => $student->subGrade];
        }

        return inertia('StudentClassTransfer/Index', [
            'search' => $search,
            'matches' => $matches,
            'student' => $student,
            'enrollments' => $enrollments,
            'results' => $results,
            'classes' => $classes,
            'years' => Year::all(['id', 'name']),
        ]);
    }

    public function store(StudentClassTransferRequest $request, StudentClassTransferService $transfer)
    {
        $data = $request->validated();
        $transfer->transfer($data, (int) $request->user()->id);

        return redirect()->route('student-class-transfer.index', ['student_id' => $data['student_id']])
            ->with('success', 'Student transferred successfully.');
    }
}
