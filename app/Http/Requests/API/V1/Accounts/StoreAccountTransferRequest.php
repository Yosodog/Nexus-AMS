<?php

namespace App\Http\Requests\API\V1\Accounts;

use App\Http\Requests\TransferRequest;
use App\Models\Account;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The accounts page's transfer rules, plus two API-only refusals: the source account must be
 * the caller's (404 otherwise, so account IDs of other members cannot be probed), and loan
 * repayments stay on the loans endpoints where the `loans:write` scope guards them.
 */
class StoreAccountTransferRequest extends TransferRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        abort_if($user->nation_id === null, Response::HTTP_FORBIDDEN, 'Your account is not linked to a nation.');

        $from = $this->input('from');

        if (is_numeric($from)) {
            $ownsSource = Account::query()
                ->whereKey((int) $from)
                ->where('nation_id', (int) $user->nation_id)
                ->exists();

            abort_unless($ownsSource, Response::HTTP_NOT_FOUND);
        }

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        $rules['to'][] = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && str_starts_with($value, 'loan_')) {
                $fail('Loan repayments are not made through account transfers. Use the loans endpoints.');
            }
        };

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => 'Choose the account to move resources out of.',
            'from.exists' => 'The source account does not exist.',
            'to.required' => 'Choose a destination: another account ID, or "nation" to withdraw to your nation.',
            'to.integer' => 'The destination must be an account ID or "nation".',
            'to.exists' => 'The destination account does not exist.',
        ];
    }
}
