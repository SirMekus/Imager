<?php

declare(strict_types=1);

namespace App\Enums;

enum CreditTransactionType: string
{
    /** Credits bought by the user. */
    case PURCHASE = 'purchase';

    /** The actual cost of a succeeded generation. */
    case CHARGE = 'charge';
}
