<?php

namespace App\Http\Requests\Institution;

use App\Models\Attendance;
use Illuminate\Validation\Rule;

class StoreAttendanceRequest extends InstitutionFormRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        return (bool) $this->user()?->hasInstitutionPermission('manage_attendance');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $institutionId = (int) $this->activeInstitution()?->id;

        return [
            'date' => ['required', 'date'],
            'class_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_classes', 'id')->where('institution_id', $institutionId),
            ],
            'section_id' => [
                'nullable',
                'integer',
                Rule::exists('sections', 'id')
                    ->where('institution_id', $institutionId)
                    ->when($this->filled('class_id'), fn ($rule) => $rule->where('academic_class_id', $this->input('class_id'))),
            ],
            'attendances' => ['required', 'array', 'min:1'],
            'attendances.*' => ['required', 'string', Rule::in(Attendance::VALID_STATUSES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => 'উপস্থিতির তারিখ নির্বাচন করা আবশ্যক।',
            'class_id.exists' => 'নির্বাচিত শ্রেণিটি বর্তমান প্রতিষ্ঠানের অন্তর্ভুক্ত নয়।',
            'section_id.exists' => 'নির্বাচিত শাখাটি বর্তমান প্রতিষ্ঠান বা শ্রেণির অন্তর্ভুক্ত নয়।',
            'attendances.required' => 'কমপক্ষে একজন শিক্ষার্থীর উপস্থিতি প্রদান করুন।',
            'attendances.*.in' => 'উপস্থিতির স্ট্যাটাসটি বৈধ নয়।',
        ];
    }
}
