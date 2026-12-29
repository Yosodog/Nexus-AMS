<?php

namespace App\Enums;

/**
 * The two grant programs whose awards can carry a "stay or pay it back" rule.
 */
enum GrantRepaymentProgram: string
{
    case Grant = 'grant';
    case CityGrant = 'city_grant';

    public function label(): string
    {
        return match ($this) {
            self::Grant => 'Grants',
            self::CityGrant => 'City grants',
        };
    }

    public function viewAbility(): string
    {
        return match ($this) {
            self::Grant => 'view-grants',
            self::CityGrant => 'view-city-grants',
        };
    }

    public function manageAbility(): string
    {
        return match ($this) {
            self::Grant => 'manage-grants',
            self::CityGrant => 'manage-city-grants',
        };
    }

    public function adminRoute(): string
    {
        return match ($this) {
            self::Grant => 'admin.grants',
            self::CityGrant => 'admin.grants.city',
        };
    }
}
