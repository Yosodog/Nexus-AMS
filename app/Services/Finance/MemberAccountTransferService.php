<?php

namespace App\Services\Finance;

use App\Exceptions\UserErrorException;
use App\Models\Account;
use App\Models\User;
use App\Services\AccountService;
use App\Services\MemberTransferService;
use App\Services\PWHelperService;
use App\Support\Finance\MemberAccountTransferResult;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The member "transfer" action: move resources from one of your accounts to another of your
 * accounts, to another member's account (which waits for their approval), or to your nation.
 *
 * The accounts page and the public API both call this, so the ownership, balance, frozen-account,
 * blockade, pending-withdrawal and withdrawal-limit rules cannot differ between them.
 */
class MemberAccountTransferService
{
    public const DESTINATION_NATION = 'nation';

    public function __construct(private readonly MemberTransferService $memberTransferService) {}

    /**
     * @param  array<string, mixed>  $input  Validated transfer input: one optional amount per resource.
     *
     * @throws ValidationException
     * @throws UserErrorException
     * @throws ModelNotFoundException
     */
    public function transfer(User $user, int $fromAccountId, int|string $destination, array $input): MemberAccountTransferResult
    {
        $transfer = [];

        foreach (PWHelperService::resources() as $resource) {
            $transfer[$resource] = $input[$resource] ?? 0;
        }

        $fromAccount = Account::findOrFail($fromAccountId);

        if ($fromAccount->nation_id !== $user->nation_id) {
            throw ValidationException::withMessages([
                'from' => ['You do not own the source account.'],
            ]);
        }

        foreach ($transfer as $resource => $amount) {
            if ($amount > $fromAccount->{$resource}) {
                throw ValidationException::withMessages([
                    $resource => [
                        "Insufficient {$resource} in source account. Available: ".number_format(
                            $fromAccount->{$resource},
                            2
                        ),
                    ],
                ]);
            }
        }

        if ($destination === self::DESTINATION_NATION) {
            $transaction = AccountService::transferToNation(
                $fromAccountId,
                $user->nation_id,
                $transfer
            );

            if ($transaction->requires_admin_approval) {
                return new MemberAccountTransferResult(
                    type: MemberAccountTransferResult::TYPE_WITHDRAWAL,
                    status: MemberAccountTransferResult::STATUS_AWAITING_APPROVAL,
                    message: 'That withdrawal was over the limit. It will be processed once approved by an admin.',
                    alertType: 'info',
                    transaction: $transaction,
                );
            }

            return new MemberAccountTransferResult(
                type: MemberAccountTransferResult::TYPE_WITHDRAWAL,
                status: MemberAccountTransferResult::STATUS_PROCESSING,
                message: 'Transfer successful!',
                alertType: 'success',
                transaction: $transaction,
            );
        }

        $toAccountId = (int) $destination;
        $toAccount = Account::findOrFail($toAccountId);

        if ($fromAccount->id === $toAccount->id) {
            throw ValidationException::withMessages([
                'to' => ['Cannot transfer resources to the same account.'],
            ]);
        }

        if ($toAccount->nation_id === $user->nation_id) {
            $transaction = AccountService::transferBetweenOwnAccounts(
                (int) $user->nation_id,
                $fromAccountId,
                $toAccountId,
                $transfer
            );

            return new MemberAccountTransferResult(
                type: MemberAccountTransferResult::TYPE_ACCOUNT_TRANSFER,
                status: MemberAccountTransferResult::STATUS_COMPLETED,
                message: 'Transfer successful!',
                alertType: 'success',
                transaction: $transaction,
            );
        }

        $memberTransfer = $this->memberTransferService->requestTransfer(
            $user,
            $fromAccountId,
            $toAccountId,
            $transfer
        );

        return new MemberAccountTransferResult(
            type: MemberAccountTransferResult::TYPE_MEMBER_TRANSFER,
            status: MemberAccountTransferResult::STATUS_AWAITING_RECIPIENT,
            message: 'Transfer request sent. Awaiting recipient approval.',
            alertType: 'info',
            memberTransfer: $memberTransfer,
        );
    }
}
