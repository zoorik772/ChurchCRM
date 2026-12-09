<?php

namespace ChurchCRM\Plugins\IcalFeeds;

use ChurchCRM\dto\SystemURLs;

/**
 * Where the downloaded ICS documents may be stored.
 *
 * The directory is chosen by the deployment, never by the plugin: an image that
 * forgot the setting must not fall back to a directory inside the web root, or
 * the cached calendars would become reachable files. A directory the web server
 * cannot write to is refused for the same reason the environment is: the plugin
 * then downloads nothing and says so on its settings page.
 */
final class CacheDirectory
{
    public const ENV_NAME = 'CHURCHCRM_ICAL_CACHE_DIR';

    /**
     * @return array{path: ?string, error: ?string} exactly one of the two is set
     */
    public static function resolve(): array
    {
        $configured = trim((string) getenv(self::ENV_NAME));
        if ($configured === '') {
            return self::failure(sprintf(
                gettext('The cache directory is not set. Point %s at a directory outside the web root and make it writable by the web server.'),
                self::ENV_NAME
            ));
        }

        $path = rtrim($configured, '/');
        if ($path === '') {
            return self::failure(sprintf(gettext('The cache directory "%s" is not a path.'), $configured));
        }

        if (!is_dir($path) && !@mkdir($path, 0700, true) && !is_dir($path)) {
            return self::failure(sprintf(gettext('The cache directory "%s" does not exist and could not be created.'), $path));
        }

        if (!is_writable($path)) {
            return self::failure(sprintf(gettext('The cache directory "%s" is not writable by the web server.'), $path));
        }

        $resolved = realpath($path);
        $documentRoot = realpath(SystemURLs::getDocumentRoot());
        if ($resolved !== false && $documentRoot !== false
            && $resolved !== $documentRoot
            && str_starts_with($resolved, rtrim($documentRoot, '/') . '/')) {
            return self::failure(sprintf(gettext('The cache directory "%s" is inside the web root. It must be outside it.'), $path));
        }

        return ['path' => $path, 'error' => null];
    }

    /**
     * @return array{path: null, error: string}
     */
    private static function failure(string $error): array
    {
        return ['path' => null, 'error' => $error];
    }
}
