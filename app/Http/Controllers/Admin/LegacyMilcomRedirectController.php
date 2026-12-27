<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Sends old Milcom v1 links, which remain in past Discord messages, to the read-only archive.
 */
class LegacyMilcomRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route('admin.milcom.archive', [
            'tab' => 'legacy',
            'legacy_type' => $request->is('admin/war-counters/*') ? 'counters' : 'plans',
        ]);
    }
}
