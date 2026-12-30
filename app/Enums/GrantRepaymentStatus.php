<?php

namespace App\Enums;

enum GrantRepaymentStatus: string
{
    case Outstanding = 'outstanding';
    case Paid = 'paid';
    case NotRequired = 'not_required';

    public function label(): string
    {
        return match ($this) {
            self::Outstanding => 'Owed',
            self::Paid => 'Paid',
            self::NotRequired => 'Not required',
        };
    }

    public function intent(): string
    {
        return match ($this) {
            self::Outstanding => 'warning',
            self::Paid => 'success',
            self::NotRequired => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Outstanding => 'exclamation-triangle',
            self::Paid => 'check-circle',
            self::NotRequired => 'minus-circle',
        };
    }

    /** @return list<self> */
    public static function resolutions(): array
    {
        return [self::Paid, self::NotRequired];
    }
}
