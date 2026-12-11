<?php

declare(strict_types=1);

namespace App\Shared\Time;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** Instants travel as UTC; Asia/Kolkata conversion is presentation only. */
final class CanonicalTime
{
    public const string DISPLAY_TIME_ZONE = 'Asia/Kolkata';

    public static function parseUtc(string $value): DateTimeImmutable
    {
        $format = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/D', $value) === 1
            ? '!Y-m-d\TH:i:s.u\Z' : '!Y-m-d\TH:i:s\Z';
        $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));

        if ($date === false || $date->format(substr($format, 1)) !== $value) {
            throw new InvalidArgumentException('Invalid UTC instant.');
        }

        return $date;
    }

    public static function utc(DateTimeInterface $instant): string
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function kolkata(DateTimeInterface $instant): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($instant)->setTimezone(new DateTimeZone(self::DISPLAY_TIME_ZONE));
    }
}
