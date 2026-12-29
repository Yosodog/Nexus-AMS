<?php

namespace App\Support\Finance;

use App\Models\MemberTransfer;
use App\Models\Transaction;

/**
 * What happened when a member moved resources out of one of their accounts.
 */
class MemberAccountTransferResult
{
    public const TYPE_ACCOUNT_TRANSFER = 'account_transfer';

    public const TYPE_MEMBER_TRANSFER = 'member_transfer';

    public const TYPE_WITHDRAWAL = 'withdrawal';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_AWAITING_RECIPIENT = 'awaiting_recipient';

    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

    public const STATUS_PROCESSING = 'processing';

    public function __construct(
        public readonly string $type,
        public readonly string $status,
        public readonly string $message,
        public readonly string $alertType,
        public readonly ?Transaction $transaction = null,
        public readonly ?MemberTransfer $memberTransfer = null,
    ) {}
}
