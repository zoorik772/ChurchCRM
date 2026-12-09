<?php

namespace ChurchCRM\Plugins\IcalFeeds;

use ChurchCRM\Utils\LoggerUtils;

/**
 * Decides when a feed goes to the network.
 *
 * A fresh cache answers without a request. A stale one is revalidated with the
 * ETag and Last-Modified the server sent last time, so an unchanged calendar
 * costs one conditional request. A failure keeps the last good document and
 * records the reason for the settings page; the calendar itself never breaks.
 */
final class FeedRepository
{
    public function __construct(
        private readonly FeedDefinition $feed,
        private readonly FeedCache $cache,
        private readonly FeedFetcher $fetcher,
        private readonly int $cacheSeconds,
    ) {
    }

    /**
     * The ICS document of this feed, or null when nothing could ever be read.
     */
    public function body(bool $force = false): ?string
    {
        $key = $this->feed->getCacheKey();
        $cached = $this->cache->body($key);

        if (!$force && $cached !== null && $this->cache->isFresh($key, $this->cacheSeconds)) {
            return $cached;
        }

        $meta = $this->cache->meta($key);
        $result = $this->fetcher->fetch($this->feed->getUrl(), $meta['etag'], $meta['lastModified']);

        if ($result['result'] === FeedFetcher::UPDATED) {
            $body = (string) $result['body'];
            $this->cache->store($key, $body, $result['etag'], $result['lastModified']);
            $this->log('info', 'refreshed', ['feed' => $this->feed->getName()]);

            return $body;
        }

        if ($result['result'] === FeedFetcher::NOT_MODIFIED) {
            $this->cache->markFresh($key);

            return $cached;
        }

        $error = $result['error'] ?? gettext('The download failed');
        $this->cache->storeFailure($key, $error);
        $this->log('warning', 'download failed', ['feed' => $this->feed->getName(), 'reason' => $error]);

        return $cached;
    }

    /**
     * @return array{updatedAt: ?int, error: ?string, errorAt: ?int}
     */
    public function status(): array
    {
        $meta = $this->cache->meta($this->feed->getCacheKey());

        return ['updatedAt' => $meta['fetchedAt'], 'error' => $meta['error'], 'errorAt' => $meta['errorAt']];
    }

    /**
     * @param array<string, mixed> $context
     */
    private function log(string $level, string $message, array $context): void
    {
        LoggerUtils::getAppLogger()->log($level, 'ical-feeds: ' . $message, $context);
    }
}
