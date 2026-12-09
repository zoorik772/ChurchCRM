<?php

namespace ChurchCRM\Plugins\IcalFeeds;

/**
 * The last ICS document downloaded for a feed, plus when it arrived.
 *
 * Files are named after a hash of the link, never after the link itself, so the
 * plugin's cache directory holds no secret. A failed refresh keeps the previous
 * document and only records the reason: the calendar then shows the last good
 * copy instead of going empty.
 */
final class FeedCache
{
    private const KEY_PATTERN = '/^[a-f0-9]{40}$/';

    public function __construct(private readonly string $directory)
    {
    }

    public function body(string $key): ?string
    {
        $path = $this->path($key, 'ics');
        if ($path === null || !is_readable($path)) {
            return null;
        }

        $body = file_get_contents($path);

        return $body === false ? null : $body;
    }

    /**
     * @return array{fetchedAt: ?int, etag: ?string, lastModified: ?string, error: ?string, errorAt: ?int}
     */
    public function meta(string $key): array
    {
        $meta = ['fetchedAt' => null, 'etag' => null, 'lastModified' => null, 'error' => null, 'errorAt' => null];

        $path = $this->path($key, 'json');
        if ($path === null || !is_readable($path)) {
            return $meta;
        }

        $stored = json_decode((string) file_get_contents($path), true);
        if (!is_array($stored)) {
            return $meta;
        }

        return [
            'fetchedAt' => isset($stored['fetchedAt']) ? (int) $stored['fetchedAt'] : null,
            'etag' => isset($stored['etag']) ? (string) $stored['etag'] : null,
            'lastModified' => isset($stored['lastModified']) ? (string) $stored['lastModified'] : null,
            'error' => isset($stored['error']) && $stored['error'] !== '' ? (string) $stored['error'] : null,
            'errorAt' => isset($stored['errorAt']) ? (int) $stored['errorAt'] : null,
        ];
    }

    public function isFresh(string $key, int $ttlSeconds): bool
    {
        $meta = $this->meta($key);
        if ($meta['fetchedAt'] === null || (time() - $meta['fetchedAt']) >= $ttlSeconds) {
            return false;
        }

        return $this->body($key) !== null;
    }

    public function store(string $key, string $body, ?string $etag, ?string $lastModified): void
    {
        $path = $this->path($key, 'ics');
        if ($path === null) {
            return;
        }

        $this->write($path, $body);
        $this->writeMeta($key, [
            'fetchedAt' => time(),
            'etag' => $etag,
            'lastModified' => $lastModified,
            'error' => null,
            'errorAt' => null,
        ]);
    }

    /** The server said the copy is current; only its age changes. */
    public function markFresh(string $key): void
    {
        $meta = $this->meta($key);
        $meta['fetchedAt'] = time();
        $meta['error'] = null;
        $meta['errorAt'] = null;
        $this->writeMeta($key, $meta);
    }

    public function storeFailure(string $key, string $error): void
    {
        $meta = $this->meta($key);
        $meta['error'] = $error;
        $meta['errorAt'] = time();
        $this->writeMeta($key, $meta);
    }

    public function forget(string $key): void
    {
        foreach (['ics', 'json'] as $extension) {
            $path = $this->path($key, $extension);
            if ($path !== null && is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @param array{fetchedAt: ?int, etag: ?string, lastModified: ?string, error: ?string, errorAt: ?int} $meta
     */
    private function writeMeta(string $key, array $meta): void
    {
        $path = $this->path($key, 'json');
        if ($path === null) {
            return;
        }

        $encoded = json_encode($meta);
        if ($encoded === false) {
            return;
        }

        $this->write($path, $encoded);
    }

    private function write(string $path, string $contents): void
    {
        if (!$this->ensureDirectory()) {
            return;
        }

        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, $contents) === false) {
            return;
        }
        @chmod($temporary, 0640);
        if (!@rename($temporary, $path)) {
            @unlink($temporary);
        }
    }

    private function ensureDirectory(): bool
    {
        if (is_dir($this->directory)) {
            return true;
        }

        return @mkdir($this->directory, 0700, true) || is_dir($this->directory);
    }

    private function path(string $key, string $extension): ?string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }

        return rtrim($this->directory, '/') . '/' . $key . '.' . $extension;
    }
}
