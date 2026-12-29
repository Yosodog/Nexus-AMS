<?php

namespace App\Http\Controllers;

use App\Services\RaidAssessmentService;
use App\Services\Raids\RaidResultsReader;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RaidResultsController extends Controller
{
    public function index(Request $request, RaidAssessmentService $assessment, RaidResultsReader $results): View
    {
        $nationId = (int) $request->user()->nation_id;
        abort_if($nationId < 1, 403);

        return view('defense.raid-results', [
            'predictions' => $results->predictions($nationId)->paginate(25),
            'assessment' => $assessment->assess(attackerNationId: $nationId),
        ]);
    }

    public function admin(RaidAssessmentService $assessment, RaidResultsReader $results): View
    {
        Gate::authorize('view-diagnostic-info');

        return view('admin.defense.raid-assessment', [
            'predictions' => $results->predictions()->paginate(50),
            'assessment' => $assessment->assess(),
        ]);
    }
}
