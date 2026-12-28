<?php

namespace App\Http\Requests\Milcom;

use App\Services\Milcom\CounterLossService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCounterReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-war-room') === true
            && $this->user()->can('manage-accounts');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'nation_id' => ['required', 'integer', 'exists:nations,id'],
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            ...array_fill_keys(
                [...CounterLossService::RESOURCES, 'unit_loss_cost', 'infra_loss_cost'],
                ['required', 'numeric', 'min:0', 'max:1000000000'],
            ),
            'note' => ['nullable', 'string', 'max:255'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'account_id.required' => 'Select an account to receive this reimbursement.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'unit_loss_cost' => 'military loss amount',
            'infra_loss_cost' => 'infrastructure loss amount',
        ];
    }
}
