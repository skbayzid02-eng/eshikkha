<?php

namespace App\Http\Requests\Institution;

use Illuminate\Validation\Rule;

class StoreExamRequest extends InstitutionFormRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        return (bool) $this->user()?->hasInstitutionPermission('manage_exams_results');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $institutionId = (int) $this->activeInstitution()?->id;

        return [
            'title' => ['required', 'string', 'max:255'],
            'exam_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('exams', 'exam_code')
                    ->where('institution_id', $institutionId)
                    ->where('academic_year_id', $this->input('academic_year_id')),
            ],
            'academic_year_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_years', 'id')->where('institution_id', $institutionId),
            ],
            'academic_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institutionId),
            ],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'পরীক্ষার শিরোনাম প্রদান করা আবশ্যক।',
            'exam_code.unique' => 'এই শিক্ষাবর্ষে এই Exam Code ইতিমধ্যেই ব্যবহৃত হয়েছে।',
            'academic_class_id.exists' => 'নির্বাচিত শ্রেণিটি এই প্রতিষ্ঠানের নয়।',
            'end_date.after_or_equal' => 'শেষ তারিখ শুরুর তারিখের আগে হতে পারবে না।',
        ];
    }
}
