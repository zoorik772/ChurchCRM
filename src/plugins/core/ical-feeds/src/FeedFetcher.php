<?php

namespace ChurchCRM\Plugins\IcalFeeds;

/**
 * Downloads one ICS document over HTTP(S).
 *
 * The link carries a token, so no error text leaves this class with the link in
 * it: every URL-shaped substring is replaced first. Redirects are followed only
 * to another http(s) address, and the download stops at MAX_BYTES.
 */
final class FeedFetcher
{
    public const UPDATED = 'updated';
    public const NOT_MODIFIED = 'not-modified';
    public const FAILED = 'failed';

    private const MAX_BYTES = 8 * 1024 * 1024;
    private const MAX_REDIRECTS = 3;
    private const USER_AGENT = 'ChurchCRM iCal Feeds';

    public function __construct(private readonly int $timeoutSeconds)
    {
    }

    /**
     * @return array{result: string, body: ?string, etag: ?string, lastModified: ?string, error: ?string}
     */
    public function fetch(string $url, ?string $etag = null, ?string $lastModified = null): array
    {
        $handle = curl_init($url);
        if ($handle === false) {
            return self::failure(gettext('The download could not be prepared'));
        }

        $requestHeaders = ['Accept: text/calendar, text/plain;q=0.8, */*;q=0.5'];
        if ($etag !== null && $etag !== '') {
            $requestHeaders[] = 'If-None-Match: ' . $etag;
        }
        if ($lastModified !== null && $lastModified !== '') {
            $requestHeaders[] = 'If-Modified-Since: ' . $lastModified;
        }

        $body = '';
        $tooLarge = false;
        $headers = [];

        curl_setopt_array($handle, [
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeoutSeconds),
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => self::MAX_REDIRECTS,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $requestHeaders,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$headers): int {
                $parts = explode(':', $header, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($header);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;

                    return 0;   // stops the transfer
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);

        curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $transportError = curl_error($handle);
        curl_close($handle);

        if ($tooLarge) {
            return self::failure(gettext('The calendar is too large to be read'));
        }
        if ($status === 304) {
            return ['result' => self::NOT_MODIFIED, 'body' => null, 'etag' => $etag, 'lastModified' => $lastModified, 'error' => null];
        }
        if ($status === 200) {
            if (!str_contains($body, 'BEGIN:VCALENDAR')) {
                return self::failure(gettext('The link did not return an iCal calendar'));
            }

            return [
                'result' => self::UPDATED,
                'body' => $body,
                'etag' => $headers['etag'] ?? null,
                'lastModified' => $headers['last-modified'] ?? null,
                'error' => null,
            ];
        }
        if ($status === 401 || $status === 403) {
            return self::failure(gettext('The link refused access'));
        }
        if ($status === 404 || $status === 410) {
            return self::failure(gettext('The link no longer exists'));
        }
        if ($status > 0) {
            return self::failure(sprintf(gettext('The server answered with code %d'), $status));
        }

        return self::failure($transportError === '' ? gettext('The download failed') : self::sanitize($transportError));
    }

    /**
     * @return array{result: string, body: null, etag: null, lastModified: null, error: string}
     */
    private static function failure(string $error): array
    {
        return ['result' => self::FAILED, 'body' => null, 'etag' => null, 'lastModified' => null, 'error' => $error];
    }

    private static function sanitize(string $message): string
    {
        $withoutLinks = preg_replace('#https?://\S+#i', '{link}', $message) ?? '';
        $singleLine = preg_replace('/\s+/', ' ', $withoutLinks) ?? '';

        return trim($singleLine);
    }
}
