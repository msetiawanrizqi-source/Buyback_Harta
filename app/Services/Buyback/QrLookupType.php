<?php

namespace App\Services\Buyback;

enum QrLookupType: string
{
    case Link = 'link';
    case Slug = 'slug';
    case ProductionCode = 'production_code';
    case Barcode = 'barcode';
}
