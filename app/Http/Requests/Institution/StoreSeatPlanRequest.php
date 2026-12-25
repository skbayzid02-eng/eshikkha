<?php

namespace App\Http\Requests\Institution;

use Illuminate\Validation\Rule;

class StoreSeatPlanRequest extends InstitutionFormRequest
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
            'exam_id' => [
                'required',
                'integer',
                Rule::exists('exams', 'id')->where('institution_id', $institutionId),
            ],
            'exam_room_id' => [
                'required',
                'integer',
                Rule::exists('exam_rooms', 'id')->where('institution_id', $institutionId),
            ],
            'invigilator_id' => [
                'nullable',
                'integer',
                Rule::exists('teachers', 'id')->where('institution_id', $institutionId),
            ],
            'rows_count' => ['nullable', 'integer', 'min:1', 'max:50'],
            'columns_count' => ['nullable', 'integer', 'min:1', 'max:20'],
            'seats_per_bench' => ['nullable', 'integer', 'min:1', 'max:6'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'exam_id.exists' => 'নির্বাচিত পরীক্ষাটি এই প্রতিষ্ঠানের নয়।',
            'exam_room_id.exists' => 'নির্বাচিত পরীক্ষার কক্ষটি এই প্রতিষ্ঠানের নয়।',
            'invigilator_id.exists' => 'নির্বাচিত পরিদর্শক এই প্রতিষ্ঠানের শিক্ষক নন।',
        ];
    }
}
