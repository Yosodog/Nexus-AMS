<?php

namespace App\Http\Requests\API\V1\Accounts;

use App\Models\MemberTransfer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListMemberTransfersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'direction' => ['nullable', 'string', Rule::in(['incoming', 'outgoing'])],
            'status' => ['nullable', 'string', Rule::in([
                MemberTransfer::STATUS_PENDING,
                MemberTransfer::STATUS_ACCEPTED,
                MemberTransfer::STATUS_DECLINED,
                MemberTransfer::STATUS_CANCELED,
            ])],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'direction.in' => 'The direction must be incoming or outgoing.',
            'status.in' => 'The status must be pending, accepted, declined or canceled.',
        ];
    }
}
