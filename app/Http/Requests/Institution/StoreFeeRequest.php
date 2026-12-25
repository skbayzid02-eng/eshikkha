<?php

namespace App\Http\Requests\Institution;

use Illuminate\Validation\Rule;

class StoreFeeRequest extends InstitutionFormRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        return (bool) $this->user()?->hasInstitutionPermission('manage_fees_accounts');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $institutionId = (int) $this->activeInstitution()?->id;

        return [
            'student_id' => [
                'required',
                'integer',
                Rule::exists('students', 'id')->where('institution_id', $institutionId),
            ],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'waiver_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'student_id.exists' => 'নির্বাচিত শিক্ষার্থী এই প্রতিষ্ঠানের অন্তর্ভুক্ত নয়।',
            'amount.min' => 'ফি-এর পরিমাণ শূন্যের বেশি হতে হবে।',
            'due_date.required' => 'জমা দেওয়ার শেষ তারিখ নির্ধারণ করা আবশ্যক।',
        ];
    }
}
