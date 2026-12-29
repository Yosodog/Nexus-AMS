<?php

namespace App\Enums;

/**
 * How Nexus found out that a member left the alliance.
 */
enum DepartureDetection: string
{
    case AllianceChange = 'alliance_change';
    case ScheduledCheck = 'scheduled_check';
}
