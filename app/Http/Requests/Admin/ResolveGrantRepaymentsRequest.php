<?php

namespace App\Http\Requests\Admin;

use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveGrantRepaymentsRequest extends FormRequest
{
    /**
     * Each flag's own program is authorized again in GrantRepaymentResolver.
     */
    public function authorize(): bool
    {
        return $this->user()?->canAny(array_map(
            fn (GrantRepaymentProgram $program): string => $program->manageAbility(),
            GrantRepaymentProgram::cases(),
        )) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'repayment_ids' => ['required', 'array', 'min:1', 'max:200'],
            'repayment_ids.*' => ['integer', 'min:1', 'distinct'],
            'resolution' => ['required', Rule::enum(GrantRepaymentStatus::class)->only(GrantRepaymentStatus::resolutions())],
        ];
    }

    /**
     * @return list<int>
     */
    public function repaymentIds(): array
    {
        return array_map(intval(...), array_values($this->validated('repayment_ids')));
    }

    public function resolution(): GrantRepaymentStatus
    {
        return GrantRepaymentStatus::from($this->validated('resolution'));
    }
}
