<?php

namespace App\Http\Requests\Score;

use App\Models\SkippedGradeSubject;
use Illuminate\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class MultipleStudentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sub_grade_id' => ['required', 'exists:sub_grades,id'],
            'teacher_id' => ['required', 'exists:users,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'year' => ['required', 'exists:years,name'],
        ];
    }
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $skipped = SkippedGradeSubject::where('sub_grade_id', $this->sub_grade_id)
                ->where('year', $this->year)
                ->where('subject_id', $this->subject_id)
                ->exists();

            if ($skipped) {
                $validator->errors()->add('subject_id', 'This subject is skipped for the selected class and year.');
            }
        });
    }
}
