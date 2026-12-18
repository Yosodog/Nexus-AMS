<?php

namespace App\Http\Requests\API\V1\Staff\Finance;

use App\Http\Requests\Admin\SendManualCityGrantRequest as AdminSendManualCityGrantRequest;
use App\Http\Requests\API\V1\Staff\Finance\Concerns\DerivesIdempotencyKeyFromHeader;

/**
 * The admin page's rules and permission check, with the idempotency key taken from the header.
 */
class SendManualCityGrantRequest extends AdminSendManualCityGrantRequest
{
    use DerivesIdempotencyKeyFromHeader;
}
