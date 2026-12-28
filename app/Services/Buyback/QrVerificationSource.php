<?php

namespace App\Services\Buyback;

enum QrVerificationSource: string
{
    case Camera = 'camera';
    case Usb = 'usb';
    case ManualLink = 'manual_link';
    case ManualCode = 'manual_code';
}
