<?php

namespace App\Support;

class DonationWeightPolicy
{
    public const MINIMUM_KG = 50;

    public static function message(): string
    {
        return 'The donor must weigh at least '.self::MINIMUM_KG.' kg at physical screening to be eligible to donate.';
    }
}
