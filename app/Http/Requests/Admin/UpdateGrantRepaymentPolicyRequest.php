<?php

namespace App\Http\Requests\Admin;

use App\Enums\GrantRepaymentProgram;
use App\Services\Settings\FinancePolicySettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGrantRepaymentPolicyRequest extends FormRequest
{
    protected $errorBag = 'grantRepaymentPolicy';

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can($this->program()->manageAbility()) ?? false;
    }

    public function program(): GrantRepaymentProgram
    {
        return $this->route('program');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'repayment_required' => ['required', 'boolean'],
            'repayment_days' => ['required', 'integer', 'min:1', 'max:'.FinancePolicySettings::MAX_GRANT_REPAYMENT_DAYS],
            'cover_existing' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'repayment_days' => 'number of days',
        ];
    }
}
