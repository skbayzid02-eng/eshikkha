<?php

namespace App\Http\Requests\Institution;

use Illuminate\Validation\Rule;

class StoreTeacherRequest extends InstitutionFormRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        return (bool) $this->user()?->hasInstitutionPermission('manage_teachers');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $institutionId = (int) $this->activeInstitution()?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'department' => ['required', 'string', 'max:100'],
            'designation' => ['required', 'string', 'max:100'],
            'employee_id' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('teachers', 'employee_id')->where('institution_id', $institutionId),
            ],
            'id_card_number' => [
                'nullable',
                'string',
                'max:60',
                Rule::unique('teachers', 'id_card_number')->where('institution_id', $institutionId),
            ],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'photo' => ['nullable', 'image', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'শিক্ষকের নাম প্রদান করা আবশ্যক।',
            'email.required' => 'ইমেইল ঠিকানা প্রদান করা আবশ্যক।',
            'employee_id.unique' => 'এই Employee ID ইতিমধ্যেই এই প্রতিষ্ঠানে ব্যবহৃত হয়েছে।',
            'id_card_number.unique' => 'এই ID Card Number ইতিমধ্যেই এই প্রতিষ্ঠানে ব্যবহৃত হয়েছে।',
        ];
    }
}
