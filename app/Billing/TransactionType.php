<?php

namespace App\Billing;

enum TransactionType: string
{
    case Purchase = 'purchase';
    case Hold = 'hold';
    case HoldRelease = 'hold_release';
    case Charge = 'charge';

    public function label(): string
    {
        return match ($this) {
            self::Purchase => 'Credits purchased',
            self::Hold => 'Reserved for generation',
            self::HoldRelease => 'Reservation released',
            self::Charge => 'Generation charge',
        };
    }
}
