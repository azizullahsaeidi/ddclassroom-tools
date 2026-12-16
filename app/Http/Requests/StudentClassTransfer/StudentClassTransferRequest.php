<?php

namespace App\Http\Requests\StudentClassTransfer;

use Illuminate\Foundation\Http\FormRequest;

class StudentClassTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'from_sub_grade_id' => ['required', 'integer', 'exists:sub_grades,id'],
            'to_sub_grade_id' => ['required', 'integer', 'different:from_sub_grade_id', 'exists:sub_grades,id'],
            'year' => ['required', 'integer', 'exists:years,name'],
            'reason' => ['required', 'string', 'max:120'],
        ];
    }
}
