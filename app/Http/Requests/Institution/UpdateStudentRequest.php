<?php

namespace App\Http\Requests\Institution;

use Illuminate\Validation\Rule;

class UpdateStudentRequest extends InstitutionFormRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        return (bool) $this->user()?->hasInstitutionPermission('manage_students');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $institutionId = (int) $this->activeInstitution()?->id;
        $studentParam = $this->route('student');
        $studentId = is_object($studentParam) ? $studentParam->id : $studentParam;

        return [
            'name' => ['required', 'string', 'max:255'],
            'academic_class_id' => [
                'required',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institutionId),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institutionId)
                    ->where('academic_class_id', $this->input('academic_class_id')),
            ],
            'roll_number' => ['nullable', 'string', 'max:50'],
            'admission_number' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('students', 'admission_number')
                    ->where('institution_id', $institutionId)
                    ->ignore($studentId),
            ],
            'gender' => ['required', 'in:male,female,other'],
            'guardian_name' => ['required', 'string', 'max:255'],
            'guardian_phone' => ['required', 'string', 'max:20'],
            'status' => ['nullable', 'in:active,inactive,transferred,graduated,archived'],
            'photo' => ['nullable', 'image', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'শিক্ষার্থীর নাম প্রদান করা আবশ্যক।',
            'academic_class_id.exists' => 'নির্বাচিত শ্রেণিটি এই প্রতিষ্ঠানের নয়।',
            'section_id.exists' => 'নির্বাচিত শাখাটি এই শ্রেণির অন্তর্ভুক্ত নয়।',
            'admission_number.unique' => 'এই ভর্তি নম্বরটি অন্য শিক্ষার্থীর জন্য ব্যবহৃত হয়েছে।',
        ];
    }
}
