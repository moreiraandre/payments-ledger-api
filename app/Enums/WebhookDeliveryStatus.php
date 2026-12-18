<?php

namespace App\Enums;

enum WebhookDeliveryStatus: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    /** Dead-letter: tentativas esgotadas; só sai daqui por reenvio manual. */
    case Dead = 'dead';
}
