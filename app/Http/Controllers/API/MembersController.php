<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Nation;
use App\Models\User;
use App\Services\AllianceMembershipService;
use App\Services\RoleDelegationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MembersController extends Controller
{
    public function __construct(private readonly RoleDelegationService $roleDelegationService) {}

    /**
     * Every nation in our alliances. Sections the caller's role may not see on the website are
     * returned as null and never queried.
     */
    public function index(Request $request, AllianceMembershipService $membershipService): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $canViewResources = $viewer->can('view-accounts');
        $canViewMilitary = $viewer->can('view-mmr') || $viewer->can('view-wars');
        $canViewDiscordLinks = $viewer->can('edit-users');

        $members = Nation::query()
            ->with([
                ...($canViewResources ? ['resources'] : []),
                ...($canViewMilitary ? ['military'] : []),
                ...($canViewDiscordLinks ? ['user.discordAccounts', 'user.roles.permissions'] : []),
            ])
            ->whereIn('alliance_id', $membershipService->getAllianceIds())
            ->orderBy('id')
            ->get()
            ->map(function (Nation $nation) use ($viewer, $canViewResources, $canViewMilitary, $canViewDiscordLinks): array {
                $showsDiscordLink = $canViewDiscordLinks && $this->canManage($viewer, $nation->user);
                $activeDiscord = $showsDiscordLink
                    ? $nation->user?->discordAccounts
                        ->whereNull('unlinked_at')
                        ->sortByDesc('linked_at')
                        ->first()
                    : null;

                $nation->unsetRelation('user');

                if (! $canViewResources) {
                    $nation->setRelation('resources', null);
                }

                if (! $canViewMilitary) {
                    $nation->setRelation('military', null);
                }

                if (! $showsDiscordLink) {
                    $nation->setAttribute('discord_id', null);
                }

                return [
                    'nation' => $nation,
                    'discord' => [
                        'nation_handle' => $nation->discord,
                        'nation_discord_id' => $nation->discord_id,
                        'account' => $activeDiscord
                            ? [
                                'discord_id' => $activeDiscord->discord_id,
                                'discord_username' => $activeDiscord->discord_username,
                                'linked_at' => $activeDiscord->linked_at,
                            ]
                            : null,
                    ],
                ];
            });

        return response()->json([
            'members' => $members,
        ]);
    }

    /**
     * The delegation rule the admin edit page applies before showing a user's linked Discord account.
     */
    private function canManage(User $viewer, ?User $member): bool
    {
        if ($member === null) {
            return true;
        }

        try {
            $this->roleDelegationService->ensureCanManageUser($viewer, $member);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }
}
