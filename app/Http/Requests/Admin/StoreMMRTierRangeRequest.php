<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMMRTierRangeRequest extends FormRequest
{
    public const MAX_TIERS = 100;

    /**
     * Highest value each small integer column on mmr_tiers can store.
     *
     * @var array<string, int>
     */
    private const COLUMN_LIMITS = [
        'barracks' => 255,
        'factories' => 255,
        'hangars' => 255,
        'drydocks' => 255,
        'missiles' => 255,
        'nukes' => 65535,
        'spies' => 255,
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('manage-mmr') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'city_from' => ['required', 'integer', 'min:1', 'max:255'],
            'city_to' => ['required', 'integer', 'gte:city_from', 'max:255'],
            'values' => ['nullable', 'array:'.implode(',', UpdateAllMMRTiersRequest::FIELDS)],
        ];

        foreach (UpdateAllMMRTiersRequest::FIELDS as $field) {
            $rules["values.{$field}"] = ['nullable', 'integer', 'min:0'];

            if (isset(self::COLUMN_LIMITS[$field])) {
                $rules["values.{$field}"][] = 'max:'.self::COLUMN_LIMITS[$field];
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['city_from', 'city_to'])) {
                return;
            }

            if ($this->integer('city_to') - $this->integer('city_from') >= self::MAX_TIERS) {
                $validator->errors()->add('city_to', 'Create at most '.self::MAX_TIERS.' tiers at a time.');
            }
        });
    }

    /**
     * Tier values with blank fields stored as zero.
     *
     * @return array<string, int>
     */
    public function tierValues(): array
    {
        return collect(UpdateAllMMRTiersRequest::FIELDS)
            ->mapWithKeys(fn (string $field): array => [$field => (int) $this->validated("values.{$field}")])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'city_from.required' => 'Enter the first city count.',
            'city_to.required' => 'Enter the last city count.',
            'city_to.gte' => 'The last city count must be the same as or higher than the first.',
            'values.*.integer' => 'MMR tier values must be whole numbers.',
            'values.*.min' => 'MMR tier values cannot be negative.',
            'values.*.max' => 'This value cannot be higher than :max.',
        ];
    }
}
