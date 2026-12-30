<?php

declare(strict_types=1);

namespace App\Application\Commercial;

enum CommercialInvoiceState: string
{
    case Draft = 'draft';
    case Open = 'open';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case PastDue = 'past_due';
    case Void = 'void';
    case Uncollectible = 'uncollectible';
}
