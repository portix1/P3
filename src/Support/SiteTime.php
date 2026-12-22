<?php
declare(strict_types=1);

namespace Portix\Support;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * 1.5.9 : l'heure du site. Les dates sont enregistrées en UTC ; elles sont saisies et affichées
 * dans le fuseau réglé dans « Identité du site ».
 */
final class SiteTime
{
    public const FALLBACK = 'Europe/Brussels';

    private static ?string $configured = null;

    public static function configure(string $timezone): void
    {
        self::$configured = $timezone !== '' ? $timezone : null;
    }

    /** Fuseau réglé, sinon celui de PHP (sauf UTC), sinon Europe/Brussels. */
    public static function zone(): DateTimeZone
    {
        foreach ([self::$configured, self::phpZone()] as $candidate) {
            if ($candidate === null || $candidate === '') {
                continue;
            }
            try {
                return new DateTimeZone($candidate);
            } catch (Throwable) {
            }
        }
        return new DateTimeZone(self::FALLBACK);
    }

    public static function automaticName(): string
    {
        return self::phpZone() ?? self::FALLBACK;
    }

    /** Valeur d'un champ « datetime-local » (heure du site) vers une date UTC enregistrable, ou null. */
    public static function fromLocalInput(string $value): ?string
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(?::\d{2})?$/D', trim($value), $match) !== 1) {
            return null;
        }
        $text = $match[1] . ' ' . $match[2];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $text, self::zone());
        // Une date impossible (31 février) est refusée au lieu d'être décalée.
        if ($date === false || $date->format('Y-m-d') !== $match[1]) {
            return null;
        }
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function toLocalInput(?string $utc): string
    {
        if ($utc === null || trim($utc) === '') {
            return '';
        }
        try {
            return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(self::zone())->format('Y-m-d\TH:i');
        } catch (Throwable) {
            return '';
        }
    }

    private static function phpZone(): ?string
    {
        $name = (string) ini_get('date.timezone');
        return $name === '' || strcasecmp($name, 'UTC') === 0 ? null : $name;
    }
}
