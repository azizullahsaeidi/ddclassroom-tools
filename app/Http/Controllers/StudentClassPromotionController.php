<?php

namespace App\Http\Controllers;

use App\Models\Enrollment;
use App\Models\SubGrade;
use App\Models\Year;
use App\Services\StudentClassPromotionService;
use Illuminate\Http\Request;

class StudentClassPromotionController extends Controller
{
    public function index(Request $request, StudentClassPromotionService $promotion)
    {
        $request->validate([
            'from_sub_grade_id' => ['nullable', 'integer', 'exists:sub_grades,id'],
            'exam_year' => ['nullable', 'integer', 'exists:years,name'],
            'year' => ['nullable', 'integer', 'exists:years,name'],
        ]);

        $occupiedClasses = Enrollment::where('year', $request->year)
            ->distinct()
            ->pluck('sub_grade_id');

        $grades = SubGrade::whereIsActive(true)->with('grade:id,number')->get();

        foreach ($grades as $grade) {
            $grade->occupied = $occupiedClasses->contains($grade->id);
        }

        $students = [];
        if ($request->from_sub_grade_id && $request->exam_year) {
            $students = $promotion->students((int) $request->from_sub_grade_id, (int) $request->exam_year);
        }

        return inertia('StudentClassPromotion/Create', [
            'grades' => $grades,
            'years' => Year::all(['id', 'name']),
            'students' => $students,
            'filters' => $request->only('from_sub_grade_id', 'exam_year', 'year'),
        ]);
    }

    public function store(Request $request, StudentClassPromotionService $promotion)
    {
        $data = $request->validate([
            'from_sub_grade_id' => ['required', 'integer', 'exists:sub_grades,id'],
            'to_sub_grade_id' => ['required', 'integer', 'different:from_sub_grade_id', 'exists:sub_grades,id'],
            'exam_year' => ['required', 'integer', 'exists:years,name'],
            'year' => ['required', 'integer', 'exists:years,name', 'gt:exam_year'],
        ]);
        $count = $promotion->promote($data, (int) $request->user()->id);

        return back()->with('success', "{$count} students promoted successfully.");
    }
}
