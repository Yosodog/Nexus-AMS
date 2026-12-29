<?php

namespace App\Http\Requests\API\V1\Staff\Finance;

use App\Services\Finance\StaffAccountService;
use Illuminate\Foundation\Http\FormRequest;

class AdjustAccountBalanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-accounts') ?? false;
    }

    /**
     * The same rules the admin account page applies.
     *
     * @return array<string, string>
     */
    public function rules(): array
    {
        return StaffAccountService::adjustmentRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Explain the adjustment in a note. It is shown in the account history.',
            'note.max' => 'The note may not be longer than 255 characters.',
        ];
    }
}
