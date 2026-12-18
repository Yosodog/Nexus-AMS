<?php

namespace App\Http\Requests\API\V1\Staff\Oversight;

use App\Http\Requests\Admin\StaffWorkQueueRequest;

/**
 * The admin work queue request, minus the parts that stay on the website: saved views and
 * federation work. Authorization and filter rules are inherited unchanged.
 */
class WorkQueueRequest extends StaffWorkQueueRequest
{
    private const WEBSITE_ONLY_TYPE_PREFIX = 'federation_';

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['saved_view']);

        return [
            ...$rules,
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'That work type does not exist or you do not have permission to see it.',
            'urgency.in' => 'The urgency must be urgent, attention or routine.',
            'sort.in' => 'The sort must be operational_priority, due, age or changed.',
            'direction.in' => 'The direction must be asc or desc.',
        ];
    }

    /**
     * The work types the caller may see through the API.
     *
     * @return array<string, string>
     */
    public function allowedTypes(): array
    {
        return array_filter(
            parent::allowedTypes(),
            static fn (string $type): bool => ! str_starts_with($type, self::WEBSITE_ONLY_TYPE_PREFIX),
            ARRAY_FILTER_USE_KEY,
        );
    }
}
