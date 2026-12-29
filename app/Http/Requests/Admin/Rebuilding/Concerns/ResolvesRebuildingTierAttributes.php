<?php

namespace App\Http\Requests\Admin\Rebuilding\Concerns;

/**
 * Turns a validated tier form into the attributes stored on a rebuilding tier.
 */
trait ResolvesRebuildingTierAttributes
{
    /**
     * @return array<string, mixed>
     */
    public function tierAttributes(): array
    {
        return [
            ...$this->validated(),
            'is_active' => $this->boolean('is_active'),
            'requirements' => $this->validated('requirements', []),
        ];
    }
}
