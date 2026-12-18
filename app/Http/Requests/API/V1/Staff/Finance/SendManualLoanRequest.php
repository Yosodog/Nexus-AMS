<?php

namespace App\Http\Requests\API\V1\Staff\Finance;

use App\Http\Requests\Admin\SendManualLoanRequest as AdminSendManualLoanRequest;
use App\Http\Requests\API\V1\Staff\Finance\Concerns\DerivesIdempotencyKeyFromHeader;

/**
 * The admin page's rules and permission check, with the idempotency key taken from the header.
 */
class SendManualLoanRequest extends AdminSendManualLoanRequest
{
    use DerivesIdempotencyKeyFromHeader;
}
