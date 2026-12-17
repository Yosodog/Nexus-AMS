<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

class StoreCityGrantRangeRequest extends StoreCityGrantRequest
{
    public const MAX_CITIES = 100;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'city_from' => ['required', 'integer', 'min:1', 'max:1000'],
            'city_to' => ['required', 'integer', 'gte:city_from', 'max:1000'],
            ...Arr::except(parent::rules(), 'city_number'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['city_from', 'city_to'])) {
                return;
            }

            if ($this->integer('city_to') - $this->integer('city_from') >= self::MAX_CITIES) {
                $validator->errors()->add(
                    'city_to',
                    'Create at most '.self::MAX_CITIES.' city grants at a time.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'city_from.required' => 'Enter the first city number.',
            'city_to.required' => 'Enter the last city number.',
            'city_to.gte' => 'The last city number must be the same as or higher than the first.',
        ];
    }
}
