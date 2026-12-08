<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * Turns the identifier a church typed on a person card (@nick, nick, a profile link
 * or a numeric id) into something a bot API can deliver to.
 */
final class Address
{
    /** Letters, digits, underscore, dot and dash; at most 64 characters. */
    private const HANDLE = '/^[A-Za-z0-9_][A-Za-z0-9_.\-]{0,63}$/';

    /**
     * A value that is already a platform id (a Telegram chat id, a MAX user id).
     */
    public static function digits(string $raw): ?string
    {
        $value = trim($raw);
        if (preg_match('/^\d{5,20}$/', $value) !== 1) {
            return null;
        }

        return $value;
    }

    /**
     * The nickname part of the value, lowercased: '@Zoorik', 'Zoorik', 'https://t.me/Zoorik'
     * and 't.me/Zoorik?start=1' all become 'zoorik'.
     *
     * @param list<string> $hostPrefixes host prefixes to strip, e.g. ['t.me/', 'telegram.me/']
     */
    public static function handle(string $raw, array $hostPrefixes): ?string
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        $value = (string) preg_replace('#^https?://#i', '', $value);
        foreach ($hostPrefixes as $prefix) {
            if (stripos($value, $prefix) === 0) {
                $value = substr($value, strlen($prefix));
                break;
            }
        }

        $value = (string) preg_split('/[?#]/', $value)[0];
        $value = rtrim(ltrim($value, '@'), '/');

        if (preg_match(self::HANDLE, $value) !== 1) {
            return null;
        }

        return mb_strtolower($value);
    }
}
