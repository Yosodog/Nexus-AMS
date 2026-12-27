<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Milcom\Enums\OperationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Milcom\StoreCounterReimbursementRequest;
use App\Models\MilcomOperation;
use App\Services\Milcom\CounterLossService;
use App\Services\Milcom\CounterReimbursementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MilcomCounterReimbursementController extends Controller
{
    public function show(MilcomOperation $operation, CounterLossService $losses): View
    {
        $this->authorize('manage-war-room');
        abort_unless($operation->type === OperationType::Counter, 404);

        return view('admin.milcom.counters.reimbursements', [
            'operation' => $operation,
            'losses' => $losses->forOperation($operation),
            'payments' => $operation->reimbursements()
                ->with(['nation:id,nation_name,leader_name', 'account:id,name', 'reimbursedByUser:id,name'])
                ->latest('id')
                ->paginate(25),
        ]);
    }

    public function store(
        StoreCounterReimbursementRequest $request,
        MilcomOperation $operation,
        CounterReimbursementService $reimbursements,
    ): RedirectResponse {
        $this->authorize('manage-war-room');
        $this->authorize('manage-accounts');
        abort_unless($operation->type === OperationType::Counter, 404);

        $page = redirect()->route('admin.milcom.counters.reimbursements.show', $operation);

        try {
            $payment = $reimbursements->pay(
                $operation,
                $request->user(),
                $request->validated(),
                $request->ip(),
            );
        } catch (ValidationException $exception) {
            return $page
                ->withErrors($exception->errors())
                ->withInput()
                ->with('alert-type', 'warning')
                ->with('alert-message', Arr::first(Arr::flatten($exception->errors())));
        }

        return $payment->wasRecentlyCreated
            ? $page->with('alert-type', 'success')->with('alert-message', 'Reimbursement paid into the member account.')
            : $page->with('alert-type', 'info')->with('alert-message', 'That reimbursement was already paid. Nothing was sent twice.');
    }
}
