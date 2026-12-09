<?php

namespace ChurchCRM\Plugins\IcalFeeds;

/**
 * One iCal feed as the church entered it: a name, a private link and a colour.
 *
 * The link is the secret: Google puts a token in the path, Outlook in the query.
 * This class is the only place that turns the stored list into feeds, and its
 * masked form is what leaves it towards a page or a log. Pages, forms and cache
 * files name a feed by key, never by URL.
 */
final class FeedDefinition
{
    private const NAME_MAX_LENGTH = 60;
    private const MAX_FEEDS = 20;

    /** Colours for a line without a usable one; black text stays readable on all. */
    private const FALLBACK_COLORS = [
        '91CAF9',
        '95E6B3',
        'FAC56E',
        'D4A4EB',
        'F4919C',
        '69D5D5',
        'F9E080',
        'F9AEDE',
        'A8BAED',
        'B2D8A8',
    ];

    public function __construct(string $name, string $url, string $color)
    {
        $this->name = trim($name);
        $this->url = trim($url);
        $this->color = self::normalizeColor($color) ?? self::colorForName($this->name);
    }

    private readonly string $name;

    private readonly string $url;

    /** Six hex digits, no leading `#`. */
    private readonly string $color;

    public function getName(): string
    {
        return $this->name;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getColor(): string
    {
        return $this->color;
    }

    /** Stable identifier for forms and pages: a hash of the link, so a rename keeps the feed. */
    public function getKey(): string
    {
        return substr(sha1($this->url), 0, 16);
    }

    /** Cache file name; FeedCache only accepts a full SHA-1. */
    public function getCacheKey(): string
    {
        return sha1($this->url);
    }

    /**
     * The link as it may be shown: scheme, host and the calendar file name.
     *
     * Path segments and the query are dropped because that is where providers
     * hide the token. A path without a calendar file name shows no segment at all.
     */
    public function maskedUrl(): string
    {
        $parts = parse_url($this->url);
        if ($parts === false || !isset($parts['host'])) {
            return '…';
        }

        $host = $parts['host'];
        if (isset($parts['port'])) {
            $host .= ':' . $parts['port'];
        }

        $scheme = $parts['scheme'] ?? 'https';
        $path = $parts['path'] ?? '';
        $file = '';
        if (preg_match('#/([A-Za-z0-9._-]+\.(?:ics|ical|ifb))$#i', $path, $matches) === 1) {
            $file = '/' . $matches[1];
        }

        return $scheme . '://' . $host . '/…' . $file;
    }

    public function toLine(): string
    {
        return $this->name . ' | ' . $this->url . ' | #' . $this->color;
    }

    public static function fromLine(string $line): ?self
    {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            return null;
        }

        $parts = array_map('trim', explode('|', $line));
        $name = $parts[0] ?? '';
        $url = $parts[1] ?? '';

        if ($name === '' || mb_strlen($name) > self::NAME_MAX_LENGTH || !self::isCalendarUrl($url)) {
            return null;
        }

        return new self($name, $url, $parts[2] ?? '');
    }

    /**
     * @return FeedDefinition[] Keyed in entry order, one per distinct link.
     */
    public static function parseList(string $raw): array
    {
        $feeds = [];
        foreach (self::lines($raw) as $line) {
            $feed = self::fromLine($line);
            if ($feed !== null && !isset($feeds[$feed->getKey()])) {
                $feeds[$feed->getKey()] = $feed;
            }
            if (count($feeds) >= self::MAX_FEEDS) {
                break;
            }
        }

        return array_values($feeds);
    }

    /**
     * @param FeedDefinition[] $feeds
     */
    public static function toList(array $feeds): string
    {
        return implode("\n", array_map(static fn (self $feed): string => $feed->toLine(), $feeds));
    }

    /** Non-empty, non-comment lines of the stored list, for reporting skipped input. */
    public static function lines(string $raw): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && !str_starts_with($line, '#')) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    public static function colorForName(string $name): string
    {
        $index = (crc32($name) & 0xffffffff) % count(self::FALLBACK_COLORS);

        return self::FALLBACK_COLORS[$index];
    }

    private static function normalizeColor(string $color): ?string
    {
        if (preg_match('/^#?([0-9a-f]{6})$/i', trim($color), $matches) !== 1) {
            return null;
        }

        return strtoupper($matches[1]);
    }

    private static function isCalendarUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true)
            && (string) parse_url($url, PHP_URL_HOST) !== '';
    }
}
