<?php

namespace ChurchCRM\Plugins\IcalFeeds;

use ChurchCRM\Plugin\AbstractPlugin;
use ChurchCRM\Plugin\Hook\HookManager;
use ChurchCRM\Plugin\Hooks;
use ChurchCRM\SystemCalendars\SystemCalendar;
use ChurchCRM\Utils\LoggerUtils;

/**
 * Turns the church's own iCal links into read-only calendars.
 *
 * The links live in one setting and are edited on the plugin page only. Nothing
 * here talks to Google or holds a key: the link a provider hands out for a
 * private calendar is the whole credential, so it never reaches a page, a log
 * or a cache file name.
 */
class IcalFeedsPlugin extends AbstractPlugin
{
    private const DEFAULT_CACHE_MINUTES = 15;
    private const MIN_CACHE_MINUTES = 1;
    private const MAX_CACHE_MINUTES = 1440;

    private const DEFAULT_TIMEOUT_SECONDS = 10;
    private const MIN_TIMEOUT_SECONDS = 3;
    private const MAX_TIMEOUT_SECONDS = 60;

    private static ?IcalFeedsPlugin $instance = null;

    /** @var array{path: ?string, error: ?string}|null */
    private ?array $cacheLocation = null;

    public function __construct(string $basePath = '')
    {
        parent::__construct($basePath);
        self::$instance = $this;
    }

    public static function getInstance(): ?IcalFeedsPlugin
    {
        return self::$instance;
    }

    public function getId(): string
    {
        return 'ical-feeds';
    }

    public function getName(): string
    {
        return gettext('iCal Feeds');
    }

    public function getDescription(): string
    {
        return gettext('Read-only calendars built from the church private iCal (ICS) links.');
    }

    public function boot(): void
    {
        HookManager::addFilter(
            Hooks::SYSTEM_CALENDARS_REGISTER,
            [$this, 'registerSystemCalendars']
        );
    }

    /**
     * The plugin page sits under Admin, because the private links are entered there.
     *
     * @return array<int, array{parent: string, label: string, url: string, icon: string, permission: string}>
     */
    public function getMenuItems(): array
    {
        return [
            [
                'parent' => 'admin',
                'label' => gettext('iCal Feeds'),
                'url' => '/plugins/ical-feeds',
                'icon' => 'fa-calendar-days',
                'permission' => 'bAdmin',
            ],
        ];
    }

    /**
     * Filter callback: one calendar per configured link.
     *
     * @param array<int, SystemCalendar> $calendars
     *
     * @return array<int, SystemCalendar>
     */
    public function registerSystemCalendars(array $calendars): array
    {
        if ($this->getCacheProblem() !== null) {
            // Without a place to keep a download the calendars stay off; the plugin page says why.
            return $calendars;
        }

        try {
            foreach ($this->getFeeds() as $feed) {
                $calendars[] = new IcalFeedCalendar($feed, $this->repository($feed));
            }
        } catch (\Throwable $e) {
            LoggerUtils::getAppLogger()->warning('ical-feeds: the calendars could not be added', [
                'reason' => $e->getMessage(),
            ]);
        }

        return $calendars;
    }

    public function isConfigured(): bool
    {
        return $this->getFeeds() !== [];
    }

    public function getConfigurationError(): ?string
    {
        if ($this->getFeeds() === []) {
            return gettext('No iCal link has been added yet.');
        }

        return $this->getCacheProblem();
    }

    /**
     * @return FeedDefinition[]
     */
    public function getFeeds(): array
    {
        return FeedDefinition::parseList($this->getConfigValue('feeds'));
    }

    public function getCacheMinutes(): int
    {
        return $this->clamp($this->getConfigValue('cacheMinutes'), self::DEFAULT_CACHE_MINUTES, self::MIN_CACHE_MINUTES, self::MAX_CACHE_MINUTES);
    }

    public function getTimeoutSeconds(): int
    {
        return $this->clamp($this->getConfigValue('timeoutSeconds'), self::DEFAULT_TIMEOUT_SECONDS, self::MIN_TIMEOUT_SECONDS, self::MAX_TIMEOUT_SECONDS);
    }

    public function getCacheDirectory(): ?string
    {
        return $this->cacheLocation()['path'];
    }

    /** Why the cache directory cannot be used, or null when it can. */
    public function getCacheProblem(): ?string
    {
        return $this->cacheLocation()['error'];
    }

    /**
     * Replace the whole list with what the admin posted.
     *
     * @return array{added: int, skipped: int} `skipped` counts lines that were not a usable feed
     */
    public function replaceFeeds(string $rawList): array
    {
        $feeds = FeedDefinition::parseList($rawList);
        $this->setConfigValue('feeds', FeedDefinition::toList($feeds));

        return [
            'added' => count($feeds),
            'skipped' => max(0, count(FeedDefinition::lines($rawList)) - count($feeds)),
        ];
    }

    public function saveSettings(int $cacheMinutes, int $timeoutSeconds): void
    {
        $this->setConfigValue('cacheMinutes', (string) $this->clamp((string) $cacheMinutes, self::DEFAULT_CACHE_MINUTES, self::MIN_CACHE_MINUTES, self::MAX_CACHE_MINUTES));
        $this->setConfigValue('timeoutSeconds', (string) $this->clamp((string) $timeoutSeconds, self::DEFAULT_TIMEOUT_SECONDS, self::MIN_TIMEOUT_SECONDS, self::MAX_TIMEOUT_SECONDS));
    }

    public function deleteFeed(string $key): bool
    {
        $feeds = $this->getFeeds();
        $remaining = [];
        $removed = null;
        foreach ($feeds as $feed) {
            if ($feed->getKey() === $key) {
                $removed = $feed;
                continue;
            }
            $remaining[] = $feed;
        }

        if ($removed === null) {
            return false;
        }

        $this->cache()?->forget($removed->getCacheKey());
        $this->setConfigValue('feeds', FeedDefinition::toList($remaining));

        return true;
    }

    /**
     * Download one feed now, ignoring the cache lifetime.
     *
     * A failure is recorded in the cache and reported on the settings page, so
     * the caller only needs to know whether the link could be read.
     */
    public function refresh(string $key): bool
    {
        $feed = $this->findFeed($key);
        if ($feed === null) {
            return false;
        }

        $repository = $this->repository($feed);
        if ($repository === null) {
            return false;
        }

        return $repository->body(true) !== null && $repository->status()['error'] === null;
    }

    /**
     * One row per feed for the settings page; the link is already masked.
     *
     * @return array<int, array{key: string, name: string, maskedUrl: string, color: string, updatedAt: ?int, error: ?string, errorAt: ?int}>
     */
    public function getFeedRows(): array
    {
        $rows = [];
        $problem = $this->getCacheProblem();
        foreach ($this->getFeeds() as $feed) {
            $repository = $problem === null ? $this->repository($feed) : null;
            $status = $repository === null
                ? ['updatedAt' => null, 'error' => $problem, 'errorAt' => null]
                : $repository->status();
            $rows[] = [
                'key' => $feed->getKey(),
                'name' => $feed->getName(),
                'maskedUrl' => $feed->maskedUrl(),
                'color' => $feed->getColor(),
                'updatedAt' => $status['updatedAt'],
                'error' => $status['error'],
                'errorAt' => $status['errorAt'],
            ];
        }

        return $rows;
    }

    private function repository(FeedDefinition $feed): ?FeedRepository
    {
        $cache = $this->cache();
        if ($cache === null) {
            return null;
        }

        return new FeedRepository($feed, $cache, new FeedFetcher($this->getTimeoutSeconds()), $this->getCacheMinutes() * 60);
    }

    private function cache(): ?FeedCache
    {
        $directory = $this->getCacheDirectory();

        return $directory === null ? null : new FeedCache($directory);
    }

    /**
     * @return array{path: ?string, error: ?string}
     */
    private function cacheLocation(): array
    {
        return $this->cacheLocation ??= CacheDirectory::resolve();
    }

    private function findFeed(string $key): ?FeedDefinition
    {
        foreach ($this->getFeeds() as $feed) {
            if ($feed->getKey() === $key) {
                return $feed;
            }
        }

        return null;
    }

    private function clamp(string $value, int $fallback, int $min, int $max): int
    {
        if (!is_numeric(trim($value))) {
            return $fallback;
        }

        return max($min, min($max, (int) $value));
    }
}
