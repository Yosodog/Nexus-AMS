<?php

namespace App\Http\Requests\Admin\WarAid;

use App\Models\WarAidRequest;
use App\Services\PWHelperService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The amounts a reviewer pays out when approving a war aid request. Shared by the admin page and the public API.
 */
class ApproveWarAidRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-war-aid') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [$resource => ['nullable', 'integer', 'min:0']])
            ->toArray();
    }

    /**
     * The full payout for callers that may leave resources out, such as the public API:
     * a resource that is missing or null is paid as the member requested it.
     *
     * @return array<string, int>
     */
    public function amountsFor(WarAidRequest $aidRequest): array
    {
        $validated = $this->validated();

        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [
                $resource => (int) ($validated[$resource] ?? $aidRequest->{$resource} ?? 0),
            ])
            ->all();
    }
}
