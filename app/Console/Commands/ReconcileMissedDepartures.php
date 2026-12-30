<?php

namespace App\Console\Commands;

use App\Services\GrantRepayments\MissedDepartureReconciler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('members:reconcile-departures')]
#[Description('Find members who left with unpaid grant commitments and were missed by the live departure alert.')]
class ReconcileMissedDepartures extends Command
{
    public function handle(MissedDepartureReconciler $reconciler): int
    {
        $result = $reconciler->run();

        $this->info(sprintf(
            'Processed %d missed departure(s); %d still member(s); %d failed.',
            $result['processed'],
            $result['still_members'],
            $result['failed'],
        ));

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
