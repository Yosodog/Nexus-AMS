<?php

namespace App\Services;

use App\Models\DirectDepositTaxBracket;

/**
 * Staff management of direct deposit tax brackets, shared by the admin page and the public API.
 */
class DirectDepositBracketService
{
    private const DEFAULT_RATE = 10;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Create the bracket for a city count with the default rate on every resource.
     */
    public function create(int|string $cityNumber): DirectDepositTaxBracket
    {
        $defaults = array_fill_keys(PWHelperService::resources(), self::DEFAULT_RATE);
        $defaults['city_number'] = $cityNumber;

        $bracket = DirectDepositTaxBracket::create($defaults);

        $this->auditLogger->success(
            category: 'finance',
            action: 'direct_deposit_bracket_created',
            subject: $bracket,
            context: [
                'data' => $defaults,
            ],
            message: 'Direct deposit tax bracket created.'
        );

        return $bracket;
    }

    /**
     * Set the provided rates on every selected bracket. Blank rates are left unchanged.
     *
     * @param  array{selected: array<int, mixed>, rates: array<string, mixed>}  $validated  Output of UpdateDirectDepositBracketsRequest.
     * @return array<string, float> The rates that were written; empty when none were provided.
     */
    public function updateRates(array $validated): array
    {
        $rates = collect(DirectDepositTaxBracket::rateFields())
            ->mapWithKeys(function ($resource) use ($validated) {
                $value = $validated['rates'][$resource] ?? null;

                return $value !== null && $value !== ''
                    ? [$resource => DirectDepositTaxBracket::normalizeTaxRate((float) $value)]
                    : [];
            })->toArray();

        if (empty($rates)) {
            return [];
        }

        DirectDepositTaxBracket::whereIn('id', $validated['selected'])
            ->update($rates);

        $this->auditLogger->success(
            category: 'finance',
            action: 'direct_deposit_brackets_updated',
            context: [
                'data' => [
                    'selected' => $validated['selected'],
                    'rates' => $rates,
                ],
            ],
            message: 'Direct deposit tax brackets updated.'
        );

        return $rates;
    }

    /**
     * Delete the selected brackets. The fallback bracket for city 0 is never deleted.
     *
     * @param  array<int, mixed>  $selected
     * @return int The number of brackets deleted.
     */
    public function delete(array $selected): int
    {
        $deleted = DirectDepositTaxBracket::whereIn('id', $selected)
            ->where('city_number', '!=', 0)
            ->delete();

        if ($deleted > 0) {
            $this->auditLogger->success(
                category: 'finance',
                action: 'direct_deposit_brackets_deleted',
                context: [
                    'data' => [
                        'selected' => $selected,
                        'deleted' => $deleted,
                    ],
                ],
                message: 'Direct deposit tax brackets deleted.'
            );
        }

        return $deleted;
    }
}
