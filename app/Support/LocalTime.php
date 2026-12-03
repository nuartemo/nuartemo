<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Contrato de datas da API: o banco guarda UTC e o painel troca horários civis
 * de America/Fortaleza no formato Y-m-d\TH:i:s, sem deslocamento.
 */
final class LocalTime
{
    public const ZONE = 'America/Fortaleza';

    public static function toApi(?DateTimeInterface $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::instance($value)->setTimezone(self::ZONE)->format('Y-m-d\TH:i:s');
    }

    public static function fromApi(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::ZONE)->utc();
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now()->setTimezone(self::ZONE);
    }
}
