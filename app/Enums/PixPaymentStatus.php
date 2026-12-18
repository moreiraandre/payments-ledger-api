<?php

namespace App\Enums;

enum PixPaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
}
