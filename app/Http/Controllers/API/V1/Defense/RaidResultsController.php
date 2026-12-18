<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Resources\API\V1\Defense\RaidPredictionResource;
use App\Services\Raids\RaidResultsReader;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RaidResultsController extends DefenseController
{
    /**
     * The caller's raid predictions and outcomes, with their accuracy summary.
     */
    public function index(Request $request, RaidResultsReader $results): AnonymousResourceCollection
    {
        $nationId = $this->nationId($request);

        return RaidPredictionResource::collection(
            $results->predictions($nationId)->paginate($this->perPage($request)),
        )->additional([
            'meta' => [
                'summary' => $results->memberSummary($nationId),
            ],
        ]);
    }
}
