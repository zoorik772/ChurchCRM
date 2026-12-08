<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * VKontakte messages API (https://dev.vk.com/method/messages.send) with a community
 * token: the church's community writes a private message to one person.
 *
 * VK wants the numeric user id, so a screen name from a profile link is resolved to
 * one through utils.resolveScreenName (see resolve()). A community may write only to
 * people who wrote to it first; VK answers error 900-902 for everybody else.
 */
final class VkChannel implements MessengerChannelInterface
{
    private const API = 'https://api.vk.com/method/';
    private const VERSION = '5.199';

    /** Error codes that mean "this person cannot be written to", not "delivery failed". */
    private const BLOCKED_CODES = [900, 901, 902, 946];

    private const INVALID_CODES = [100, 113];

    public function __construct(private readonly string $token)
    {
    }

    public function getId(): string
    {
        return 'vk';
    }

    public function getLabel(): string
    {
        return gettext('VKontakte');
    }

    public function isReady(): bool
    {
        return $this->token !== '';
    }

    public function target(string $raw): ?string
    {
        $handle = Address::handle($raw, ['vk.com/', 'm.vk.com/', 'vkontakte.ru/', 'm.vkontakte.ru/']);
        if ($handle === null) {
            return null;
        }
        if (preg_match('/^id(\d{1,15})$/', $handle, $matches) === 1) {
            return self::numeric($matches[1]);
        }

        return self::numeric($handle);
    }

    public function key(string $raw): ?string
    {
        if ($this->target($raw) !== null) {
            return null;
        }

        return Address::handle($raw, ['vk.com/', 'm.vk.com/', 'vkontakte.ru/', 'm.vkontakte.ru/']);
    }

    public function send(string $target, string $text): SendOutcome
    {
        $result = $this->call('messages.send', [
            'user_id' => $target,
            'message' => $text,
            'random_id' => random_int(1, 2147483647),
        ]);

        if ($result['ok']) {
            return SendOutcome::sent();
        }
        if (in_array($result['code'], self::BLOCKED_CODES, true)) {
            return SendOutcome::blocked($result['error']);
        }
        if (in_array($result['code'], self::INVALID_CODES, true)) {
            return SendOutcome::invalid($result['error']);
        }

        return SendOutcome::failed($result['error']);
    }

    public function test(): array
    {
        if (!$this->isReady()) {
            return ['success' => false, 'message' => gettext('The VKontakte community token is not set.')];
        }

        $result = $this->call('groups.getById', []);
        if (!$result['ok']) {
            return ['success' => false, 'message' => sprintf(gettext('VKontakte rejected the token: %s'), $result['error'])];
        }

        $group = is_array($result['result']) ? ($result['result'][0] ?? $result['result']) : [];
        $name = is_array($group) ? (string) ($group['name'] ?? '') : '';

        return [
            'success' => true,
            'message' => sprintf(gettext('Connected to the VKontakte community %s.'), $name),
            'details' => ['name' => $name],
        ];
    }

    /**
     * The numeric id behind a profile link or screen name, or null when VK does not
     * know it or the token may not look it up.
     */
    public function resolve(string $raw): ?string
    {
        $handle = $this->key($raw);
        if ($handle === null) {
            return null;
        }

        $result = $this->call('utils.resolveScreenName', ['screen_name' => $handle]);
        $found = $result['result'];
        if (!$result['ok'] || !is_array($found) || ($found['type'] ?? '') !== 'user') {
            return null;
        }

        return self::numeric((string) ($found['object_id'] ?? ''));
    }

    private static function numeric(string $value): ?string
    {
        if (!ctype_digit($value)) {
            return null;
        }
        $id = ltrim($value, '0');

        return $id === '' ? null : $id;
    }

    /**
     * @param array<string, string|int> $payload
     *
     * @return array{ok: bool, code: int, error: string, result: mixed}
     */
    private function call(string $method, array $payload): array
    {
        $response = Http::request(
            'POST',
            self::API . $method,
            $payload + ['access_token' => $this->token, 'v' => self::VERSION],
            [],
            15,
            false
        );

        if ($response['error'] !== '') {
            return ['ok' => false, 'code' => 0, 'error' => $response['error'], 'result' => null];
        }

        $body = $response['body'] ?? [];
        $error = is_array($body['error'] ?? null) ? $body['error'] : null;
        $ok = $error === null && array_key_exists('response', $body);

        return [
            'ok' => $ok,
            'code' => $ok ? 0 : (int) ($error['error_code'] ?? 0),
            'error' => $ok ? '' : (string) ($error['error_msg'] ?? gettext('Unexpected response from VKontakte')),
            'result' => $body['response'] ?? null,
        ];
    }
}
