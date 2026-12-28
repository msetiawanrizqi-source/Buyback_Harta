<?php

namespace App\Services\Buyback;

final class UnsupportedLookupException extends QrLookupException
{
    public function __construct()
    {
        parent::__construct(
            QrLookupFailure::UnsupportedLookup,
            'Pencarian kode produksi belum didukung oleh kontrak API QREM.',
        );
    }
}
