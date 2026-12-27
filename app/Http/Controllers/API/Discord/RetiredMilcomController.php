<?php

namespace App\Http\Controllers\API\Discord;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Answers the Milcom v1 endpoints that Discord bots released before the removal still call.
 */
class RetiredMilcomController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $message = 'This action belonged to the old Milcom and is no longer available. Use Milcom on the website instead.';

        return response()->json([
            'message' => $message,
            'error' => [
                'code' => 'legacy_milcom_gone',
                'message' => $message,
            ],
            'meta' => ['contract_version' => 1],
        ], 410);
    }
}
