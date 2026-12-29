<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\Grants;
use Illuminate\Http\Request;

/**
 * One grant with its requirements and how the caller's nation measures up.
 */
class GrantDetailResource extends GrantResource
{
    /**
     * @param  array{passes: bool, failures: array<int, string>, summary: array<int, string>}  $eligibility
     * @param  list<string>  $applicationBlockers
     */
    public function __construct(
        Grants $grant,
        private readonly array $eligibility,
        private readonly bool $alreadyReceived,
        private readonly array $applicationBlockers,
    ) {
        parent::__construct($grant);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'requirements' => array_values($this->eligibility['summary']),
            'eligibility' => [
                'passes' => (bool) $this->eligibility['passes'],
                'failures' => array_values($this->eligibility['failures']),
            ],
            'already_received' => $this->alreadyReceived,
            'application' => [
                'can_apply' => $this->applicationBlockers === [],
                'blocked_by' => $this->applicationBlockers,
            ],
        ];
    }
}
