<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * Telegram Bot API. Private messages go to a numeric chat id only: a person
 * becomes addressable after they press Start in the church's bot once, and the
 * bot learns that chat from getUpdates (see fetchUpdates()).
 */
final class TelegramChannel implements MessengerChannelInterface
{
    private const API = 'https://api.telegram.org/bot';

    public function __construct(private readonly string $token)
    {
    }

    public function getId(): string
    {
        return 'telegram';
    }

    public function getLabel(): string
    {
        return gettext('Telegram');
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
        return Address::handle($raw, ['t.me/', 'telegram.me/', 'telegram.dog/']);
    }

    public function send(string $target, string $text): SendOutcome
    {
        $result = $this->call('sendMessage', [
            'chat_id' => $target,
            'text' => $text,
            'disable_web_page_preview' => true,
        ]);

        if ($result['ok']) {
            return SendOutcome::sent();
        }

        $detail = $result['error'];
        if ($result['code'] === 403 || stripos($detail, 'blocked') !== false || stripos($detail, 'chat not found') !== false) {
            return SendOutcome::blocked($detail);
        }
        if ($result['code'] === 400) {
            return SendOutcome::invalid($detail);
        }

        return SendOutcome::failed($detail);
    }

    public function test(): array
    {
        if (!$this->isReady()) {
            return ['success' => false, 'message' => gettext('The Telegram bot token is not set.')];
        }

        $result = $this->call('getMe');
        if (!$result['ok']) {
            return ['success' => false, 'message' => sprintf(gettext('Telegram rejected the token: %s'), $result['error'])];
        }

        $username = is_array($result['result']) ? (string) ($result['result']['username'] ?? '') : '';

        return [
            'success' => true,
            'message' => sprintf(gettext('Connected to the Telegram bot @%s.'), $username),
            'details' => ['username' => $username],
        ];
    }

    /**
     * Reads the private chats the bot was started from since $offset.
     *
     * @return array{ok: bool, error: string, offset: int, chats: array<string, string>} nickname => chat id
     */
    public function fetchUpdates(int $offset): array
    {
        $result = $this->call('getUpdates', [
            'offset' => $offset,
            'timeout' => 0,
            'limit' => 100,
            'allowed_updates' => ['message'],
        ]);

        if (!$result['ok']) {
            return ['ok' => false, 'error' => $result['error'], 'offset' => $offset, 'chats' => []];
        }

        $chats = [];
        $next = $offset;
        foreach ((array) $result['result'] as $update) {
            if (!is_array($update)) {
                continue;
            }
            $next = max($next, (int) ($update['update_id'] ?? 0) + 1);

            $chat = $update['message']['chat'] ?? null;
            if (!is_array($chat) || ($chat['type'] ?? '') !== 'private') {
                continue;
            }
            $username = mb_strtolower((string) ($chat['username'] ?? ''));
            $chatId = (string) ($chat['id'] ?? '');
            if ($username !== '' && $chatId !== '') {
                $chats[$username] = $chatId;
            }
        }

        return ['ok' => true, 'error' => '', 'offset' => $next, 'chats' => $chats];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{ok: bool, code: int, error: string, result: mixed}
     */
    private function call(string $method, array $payload = []): array
    {
        $response = Http::request(
            $payload === [] ? 'GET' : 'POST',
            self::API . $this->token . '/' . $method,
            $payload
        );

        if ($response['error'] !== '') {
            return ['ok' => false, 'code' => 0, 'error' => $response['error'], 'result' => null];
        }

        $body = $response['body'] ?? [];
        $ok = ($body['ok'] ?? false) === true;

        return [
            'ok' => $ok,
            'code' => $response['status'],
            'error' => $ok ? '' : (string) ($body['description'] ?? gettext('Unexpected response from Telegram')),
            'result' => $body['result'] ?? null,
        ];
    }
}
