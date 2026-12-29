<?php

namespace App\Http\Controllers;

use App\Services\AllianceMemberEligibilityService;
use App\Services\CounterFinderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CounterFinderController extends Controller
{
    public function index(
        Request $request,
        CounterFinderService $counterFinder,
        AllianceMemberEligibilityService $memberEligibilityService,
        ?int $nation = null
    ): View|RedirectResponse {
        $this->authorize('view-wars');
        $memberEligibilityService->nationFor($request->user());

        $targetNation = null;

        if ($nation !== null) {
            $targetNation = $counterFinder->findTarget($nation);

            if (! $targetNation) {
                return redirect()
                    ->route('defense.counters')
                    ->with(['alert-message' => 'Target nation not found.', 'alert-type' => 'error']);
            }

            $nations = $counterFinder->rosterAgainst($targetNation);
        } else {
            $nations = $counterFinder->roster();
        }

        return view('defense.counters', [
            'target' => $targetNation,
            'nations' => $nations,
        ]);
    }
}
