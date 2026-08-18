<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case CONFIRMED = 'confirmed';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::PENDING => in_array($status, [
                self::CONFIRMED,
                self::CANCELLED,
            ]),

            self::CONFIRMED => in_array($status, [
                self::COMPLETED,
                self::CANCELLED,
            ]),

            self::COMPLETED,
            self::CANCELLED => false,
        };
    }
}
