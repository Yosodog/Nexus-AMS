<?php

namespace App\Http\Requests\Admin;

use App\Services\CityGrantTierService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class BulkUpdateCityGrantsRequest extends UpdateCityGrantRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Only the fields named in `fields` are validated and saved.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'grant_ids' => ['required', 'array', 'min:1'],
            'grant_ids.*' => ['integer', 'exists:city_grants,id'],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*' => ['string', Rule::in(CityGrantTierService::BULK_EDITABLE_FIELDS)],
            ...Arr::only(parent::rules(), $this->selectedFields()),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function selectedFields(): array
    {
        return array_values(array_intersect(
            CityGrantTierService::BULK_EDITABLE_FIELDS,
            array_filter(Arr::wrap($this->input('fields')), is_string(...))
        ));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'grant_ids.required' => 'Select at least one city grant.',
            'grant_ids.*.exists' => 'One of the selected city grants no longer exists.',
            'fields.required' => 'Choose at least one field to change.',
        ];
    }
}
