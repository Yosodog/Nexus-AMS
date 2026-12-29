<?php

namespace App\Http\Requests\API\V1\Member;

use App\Http\Requests\Alerts\StoreAlertSubscriptionRequest;
use App\Services\Alerts\AlertEventCatalog;

/**
 * The alert center's own validation, minus the form's `submit_action` switch:
 * the API has separate endpoints for saving, previewing and testing a draft.
 */
class StoreAlertRequest extends StoreAlertSubscriptionRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(AlertEventCatalog $catalog): array
    {
        return [
            ...parent::rules($catalog),
            'submit_action' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'submit_action.prohibited' => 'Use POST /alerts/preview or POST /alerts/test instead of submit_action.',
        ];
    }
}
