<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case ACTIVE = 'active';
    case CONFIRMED = 'confirmed';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';
}
