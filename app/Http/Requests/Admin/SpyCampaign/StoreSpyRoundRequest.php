<?php

namespace App\Http\Requests\Admin\SpyCampaign;

use App\Enums\SpyOperationType;
use App\Models\SpyCampaign;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Adds a round to a spy campaign. Shared by the admin page and the public API.
 */
class StoreSpyRoundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-spies') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'op_type' => ['required', 'in:'.implode(',', SpyOperationType::values())],
            'round_number' => ['nullable', 'integer', 'min:1', 'max:255'],
            'min_success_chance' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $campaign = $this->route('spyCampaign');
            $roundNumber = $this->input('round_number');

            if (! $campaign instanceof SpyCampaign || ! is_numeric($roundNumber) || $validator->errors()->has('round_number')) {
                return;
            }

            if ($campaign->rounds()->where('round_number', (int) $roundNumber)->exists()) {
                $validator->errors()->add('round_number', 'This campaign already has a round with that number.');
            }
        });
    }
}
