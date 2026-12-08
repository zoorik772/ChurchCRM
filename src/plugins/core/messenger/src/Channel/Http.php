<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * The single place the channels talk HTTP, so every failure is reported to the page
 * as a status plus a message instead of an exception.
 */
final class Http
{
    /**
     * @param array<string, mixed>  $payload
     * @param list<string>          $headers
     * @param bool                  $jsonBody send the payload as JSON, false for a form body
     *
     * @return array{status: int, body: array<string, mixed>|null, error: string}
     */
    public static function request(string $method, string $url, array $payload = [], array $headers = [], int $timeout = 15, bool $jsonBody = true): array
    {
        $handle = curl_init();
        if ($handle === false) {
            return ['status' => 0, 'body' => null, 'error' => 'curl is not available'];
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
        ];

        if (strtoupper($method) === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $jsonBody
                ? json_encode($payload, JSON_UNESCAPED_UNICODE)
                : http_build_query($payload);
            $options[CURLOPT_HTTPHEADER][] = $jsonBody
                ? 'Content-Type: application/json'
                : 'Content-Type: application/x-www-form-urlencoded';
        } elseif ($payload !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($payload);
        }

        $options[CURLOPT_URL] = $url;
        curl_setopt_array($handle, $options);

        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = $raw === false ? curl_error($handle) : '';
        curl_close($handle);

        $body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        return [
            'status' => $status,
            'body' => is_array($body) ? $body : null,
            'error' => $error,
        ];
    }
}
