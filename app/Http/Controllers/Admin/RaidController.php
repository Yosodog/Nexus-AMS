<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Raids\StoreNoRaidAllianceRequest;
use App\Http\Requests\Admin\Raids\UpdateRaidTopCapRequest;
use App\Models\NoRaidList;
use App\Services\RaidPolicyService;
use App\Services\SettingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;

class RaidController extends Controller
{
    use AuthorizesRequests;

    public function __construct(private readonly RaidPolicyService $raidPolicy) {}

    /**
     * @return Factory|View|Application|object
     *
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('view-raids');

        $noRaidList = NoRaidList::orderBy('alliance_id')->with('alliance')->get();
        $topCap = SettingService::getTopRaidable();

        return view('admin.defense.raids', [
            'noRaidList' => $noRaidList,
            'topCap' => $topCap,
        ]);
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function storeNoRaid(StoreNoRaidAllianceRequest $request)
    {
        $this->authorize('manage-raids');

        $this->raidPolicy->addNoRaidAlliance((int) $request->validated('alliance_id'));

        return redirect()->route('admin.raids.index')->with('alert-message', 'Alliance added to no-raid list')->with('alert-type', 'success');
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function destroyNoRaid(int $id)
    {
        $this->authorize('manage-raids');

        $this->raidPolicy->removeNoRaidEntry($id);

        return redirect()->route('admin.raids.index')->with('alert-message', 'Alliance removed from no-raid list')->with('alert-type', 'success');
    }

    /**
     * @return RedirectResponse
     *
     * @throws AuthorizationException
     */
    public function updateTopCap(UpdateRaidTopCapRequest $request)
    {
        $this->authorize('manage-raids');

        $this->raidPolicy->updateTopCap((int) $request->validated('top_cap'));

        return redirect()->route('admin.raids.index')->with('alert-message', 'Top alliance cap updated')->with('alert-type', 'success');
    }
}
