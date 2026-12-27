<?php

namespace App\Enums\Subscriber;

enum ZatcaDocumentStatus: string
{
    case Pending = 'pending';
    case Reported = 'reported';
    case Failed = 'failed';
}
