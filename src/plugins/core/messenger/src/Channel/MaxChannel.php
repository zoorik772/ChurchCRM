<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * MAX Bot API (https://dev.max.ru/docs-api): requests go to platform-api2.max.ru
 * with the bot token in the Authorization header, a message is POST /messages.
 *
 * The recipient parameter follows the query-parameter style of the platform
 * (user_id for a private chat). Confirm it with a real bot token before relying
 * on MAX delivery: the Telegram channel is the one exercised end to end today.
 */
final class MaxChannel implements MessengerChannelInterface
{
    private const API = 'https://platform-api2.max.ru';

    public function __construct(private readonly string $token)
    {
    }

    public function getId(): string
    {
        return 'max';
    }

    public function getLabel(): string
    {
        return gettext('MAX');
    }

    public function isReady(): bool
    {
        return $this->token !== '';
    }

    public function target(string $raw): ?string
    {
        return Address::digits($raw);
    }

    public function key(string $raw): ?string
    {
        return Address::handle($raw, ['max.ru/u/', 'max.ru/']);
    }

    public function send(string $target, string $text): SendOutcome
    {
        $response = Http::request(
            'POST',
            self::API . '/messages?user_id=' . rawurlencode($target),
            ['text' => $text],
            $this->authHeaders()
        );

        $body = $response['body'] ?? [];
        if ($response['error'] !== '') {
            return SendOutcome::failed($response['error']);
        }
        if (($body['success'] ?? true) === false) {
            $detail = (string) ($body['message'] ?? $body['code'] ?? gettext('Unexpected response from MAX'));

            return stripos($detail, 'blocked') !== false || stripos($detail, 'denied') !== false
                ? SendOutcome::blocked($detail)
                : SendOutcome::failed($detail);
        }
        if ($response['status'] >= 400) {
            return SendOutcome::failed(sprintf(gettext('MAX returned HTTP %d'), $response['status']));
        }

        return SendOutcome::sent();
    }

    public function test(): array
    {
        if (!$this->isReady()) {
            return ['success' => false, 'message' => gettext('The MAX bot token is not set.')];
        }

        $response = Http::request('GET', self::API . '/me', [], $this->authHeaders());
        $body = $response['body'] ?? [];
        if ($response['error'] !== '' || $response['status'] >= 400) {
            $detail = $response['error'] !== '' ? $response['error'] : (string) ($body['message'] ?? $response['status']);

            return ['success' => false, 'message' => sprintf(gettext('MAX rejected the token: %s'), $detail)];
        }

        $name = (string) ($body['name'] ?? $body['username'] ?? '');

        return [
            'success' => true,
            'message' => sprintf(gettext('Connected to the MAX bot %s.'), $name),
            'details' => ['name' => $name],
        ];
    }

    /**
     * @return list<string>
     */
    private function authHeaders(): array
    {
        return ['Authorization: ' . $this->token];
    }
}
