<?php

namespace App\Listeners;

use App\Enums\AlliancePositionEnum;
use App\Enums\DepartureDetection;
use App\Events\NationAllianceChanged;
use App\Services\AllianceDepartureService;
use App\Services\AllianceMembershipService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class SendAllianceDepartureDiscordNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly AllianceMembershipService $membershipService,
        private readonly AllianceDepartureService $departureService,
    ) {}

    /**
     * Handle the event.
     */
    public function handle(NationAllianceChanged $event): void
    {
        if (! $event->changedAlliance()) {
            return;
        }

        if (! $event->oldAllianceId
            || ! $this->membershipService->contains($event->oldAllianceId)
            || $this->membershipService->contains($event->newAllianceId)
            || $event->oldAlliancePosition === AlliancePositionEnum::APPLICANT->value
        ) {
            return;
        }

        $this->departureService->process(
            $event->nation,
            $event->oldAllianceId,
            DepartureDetection::AllianceChange,
        );
    }
}
