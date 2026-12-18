<?php

namespace App\Http\Requests\API\V1\Staff\Finance;

use App\Services\Finance\StaffWithdrawalService;
use Illuminate\Foundation\Http\FormRequest;

class DenyWithdrawalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-accounts') ?? false;
    }

    /**
     * The same rules the admin account page applies.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return StaffWithdrawalService::denialRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Give the reason for the denial. The member is told this reason.',
            'reason.max' => 'The reason may not be longer than 500 characters.',
        ];
    }
}
