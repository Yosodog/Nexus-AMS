<?php

namespace App\Http\Controllers;

use App\Exceptions\UserErrorException;
use App\Http\Requests\PurchaseLotteryTicketsRequest;
use App\Models\Account;
use App\Models\LotteryDrawing;
use App\Services\AccountService;
use App\Services\AllianceMemberEligibilityService;
use App\Services\LotteryService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LotteryController extends Controller
{
    public function index(
        LotteryService $lotteryService,
        AllianceMemberEligibilityService $eligibilityService,
    ): View {
        $user = request()->user();

        if (! $user) {
            abort(403);
        }

        $eligibilityService->nationFor($user);

        $drawing = $lotteryService->currentDrawing();
        $accounts = AccountService::getAccountsByUser($user);
        $myTickets = $lotteryService->memberTicketsQuery($user, $drawing)
            ->paginate(48)
            ->withQueryString();
        $recentDrawings = $lotteryService->recentDrawnDrawings();

        return view('lottery.index', [
            'drawing' => $drawing,
            'accounts' => $accounts,
            'myTickets' => $myTickets,
            'recentDrawings' => $recentDrawings,
            'remainingTicketCount' => $lotteryService->remainingTicketCount($drawing),
            'remainingNationTicketCount' => $lotteryService->remainingNationTicketCount($drawing, $user->nation_id),
            'purchaseIdempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    public function store(
        PurchaseLotteryTicketsRequest $request,
        LotteryService $lotteryService,
    ): RedirectResponse {
        try {
            $account = Account::query()->findOrFail($request->integer('account_id'));
            $drawing = LotteryDrawing::query()->findOrFail($request->integer('drawing_id'));
            $tickets = $lotteryService->purchaseTickets(
                $request->user(),
                $account,
                $drawing,
                $request->integer('quantity'),
                $request->string('idempotency_key')->toString(),
                $request->ip(),
            );

            return redirect()->back()->with([
                'alert-message' => sprintf(
                    'Purchased %d %s: %s',
                    $tickets->count(),
                    str('ticket')->plural($tickets->count()),
                    $tickets->pluck('code')->join(', '),
                ),
                'alert-type' => 'success',
            ]);
        } catch (ValidationException $exception) {
            return redirect()->back()->withErrors($exception->errors())->withInput()->with('alert-type', 'error');
        } catch (UserErrorException $exception) {
            return redirect()->back()->withErrors($exception->getMessage())->withInput()->with('alert-type', 'error');
        } catch (Exception $exception) {
            Log::error('Lottery ticket purchase failed', [
                'message' => $exception->getMessage(),
                'user_id' => $request->user()?->id,
                'account_id' => $request->input('account_id'),
                'quantity' => $request->input('quantity'),
            ]);

            return redirect()->back()
                ->withErrors('We could not confirm this purchase. Refresh your ticket list before retrying; this request is protected against duplicate charges.')
                ->withInput()
                ->with('alert-type', 'error');
        }
    }
}
