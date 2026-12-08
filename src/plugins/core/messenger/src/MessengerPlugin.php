<?php

namespace ChurchCRM\Plugins\Messenger;

use ChurchCRM\Plugin\AbstractPlugin;
use ChurchCRM\Plugins\Messenger\Channel\MaxChannel;
use ChurchCRM\Plugins\Messenger\Channel\MessengerChannelInterface;
use ChurchCRM\Plugins\Messenger\Channel\TelegramChannel;
use ChurchCRM\Plugins\Messenger\Channel\VkChannel;

/**
 * Personal messages from the church's own bot to the people in the People Cart.
 *
 * The chat the SMM team posts into is not this plugin's business: every message
 * here is a private message to one person, sent by the bot account the church
 * registered. Telegram and MAX only deliver to a numeric id, and a person gets
 * one when they start the bot, so the plugin keeps the nickname => id map the
 * bot learns from its updates (plugin.messenger.bindings). VKontakte works the
 * same way: a screen name is resolved to the numeric id VK accepts.
 */
class MessengerPlugin extends AbstractPlugin
{
    /** Bot tokens keyed by channel, as stored in the plugin settings. */
    private const TOKEN_KEYS = [
        'telegram' => 'telegramToken',
        'max' => 'maxToken',
        'vk' => 'vkToken',
    ];

    /** Switches keyed by channel, as stored in the plugin settings. */
    private const ENABLED_KEYS = [
        'telegram' => 'telegramEnabled',
        'max' => 'maxEnabled',
        'vk' => 'vkEnabled',
    ];

    private static ?MessengerPlugin $instance = null;

    public function __construct(string $basePath = '')
    {
        parent::__construct($basePath);
        self::$instance = $this;
    }

    public static function getInstance(): ?MessengerPlugin
    {
        return self::$instance;
    }

    public function getId(): string
    {
        return 'messenger';
    }

    public function getName(): string
    {
        return gettext('Messenger (Telegram / MAX / VK)');
    }

    public function getDescription(): string
    {
        return gettext('Send a private message from the church bot to the people in the cart, and report who received it.');
    }

    public function boot(): void
    {
    }

    public function activate(): void
    {
    }

    public function deactivate(): void
    {
        // Settings and known chats are kept for reactivation.
    }

    public function uninstall(): void
    {
    }

    /**
     * @param array<string, string|null> $tokens channel id => token override (null keeps the saved one)
     *
     * @return array<string, MessengerChannelInterface>
     */
    public function getChannels(array $tokens = []): array
    {
        $telegramToken = $tokens['telegram'] ?? (string) $this->getConfigValue(self::TOKEN_KEYS['telegram']);
        $maxToken = $tokens['max'] ?? (string) $this->getConfigValue(self::TOKEN_KEYS['max']);
        $vkToken = $tokens['vk'] ?? (string) $this->getConfigValue(self::TOKEN_KEYS['vk']);

        return [
            'telegram' => new TelegramChannel((string) $telegramToken),
            'max' => new MaxChannel((string) $maxToken),
            'vk' => new VkChannel((string) $vkToken),
        ];
    }

    private function isChannelEnabled(string $channelId): bool
    {
        $key = self::ENABLED_KEYS[$channelId] ?? null;
        if ($key === null) {
            return false;
        }

        $raw = strtolower(trim($this->getConfigValue($key)));

        // A channel that was never switched off stays on once its token is set.
        return $raw === '' || in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * @param string[] $channelIds
     *
     * @return array<string, MessengerChannelInterface>
     */
    public function getReadyChannels(array $channelIds): array
    {
        $ready = [];
        foreach ($this->getChannels() as $channelId => $channel) {
            if (in_array($channelId, $channelIds, true) && $this->isChannelEnabled($channelId) && $channel->isReady()) {
                $ready[$channelId] = $channel;
            }
        }

        return $ready;
    }

    /**
     * @return list<array{id: string, label: string, enabled: bool, ready: bool}>
     */
    public function getChannelSummaries(): array
    {
        $summaries = [];
        foreach ($this->getChannels() as $channelId => $channel) {
            $summaries[] = [
                'id' => $channelId,
                'label' => $channel->getLabel(),
                'enabled' => $this->isChannelEnabled($channelId),
                'ready' => $channel->isReady(),
            ];
        }

        return $summaries;
    }

    public function isConfigured(): bool
    {
        return $this->getReadyChannels(array_keys(self::TOKEN_KEYS)) !== [];
    }

    public function getConfigurationError(): ?string
    {
        return $this->isConfigured()
            ? null
            : gettext('No bot token is saved: set the Telegram, MAX or VKontakte token in the plugin settings.');
    }

    /**
     * Tests every channel that has a token, using the values typed in the settings form.
     *
     * @param array<string, string> $settings
     *
     * @return array{success: bool, message: string}
     */
    public function testWithSettings(array $settings): array
    {
        $tokens = [];
        foreach (self::TOKEN_KEYS as $channelId => $key) {
            $typed = trim((string) ($settings[$key] ?? ''));
            $tokens[$channelId] = $typed === '' ? null : $typed;
        }

        $messages = [];
        $success = false;
        foreach ($this->getChannels($tokens) as $channel) {
            if (!$channel->isReady()) {
                continue;
            }
            $result = $channel->test();
            $messages[] = $result['message'];
            $success = $success || $result['success'];
        }

        if ($messages === []) {
            return ['success' => false, 'message' => gettext('Set at least one bot token to test the connection.')];
        }

        return ['success' => $success, 'message' => implode(' ', $messages)];
    }

    /**
     * @return array<string, array<string, string>> channel id => nickname => platform id
     */
    public function getBindings(): array
    {
        $raw = $this->getConfigValue('bindings');
        $decoded = $raw === '' ? [] : json_decode($raw, true);
        $bindings = [];

        foreach (array_keys(self::TOKEN_KEYS) as $channelId) {
            $known = is_array($decoded) && is_array($decoded[$channelId] ?? null) ? $decoded[$channelId] : [];
            $bindings[$channelId] = [];
            foreach ($known as $nickname => $target) {
                if (is_string($nickname) && $nickname !== '' && (is_string($target) || is_numeric($target))) {
                    $bindings[$channelId][mb_strtolower($nickname)] = (string) $target;
                }
            }
        }

        return $bindings;
    }

    /**
     * Learns the delivery targets the platforms already know: the Telegram chats the
     * bot was started from since the last poll, and the numeric VK ids behind the
     * screen names on the cart cards, so a "@nick" becomes a delivery target.
     *
     * @param list<array{personId: int, name: string, values: array<string, string>}> $rows people of the cart
     *
     * @return array{ok: bool, message: string, added: int}
     */
    public function refreshBindings(array $rows = []): array
    {
        $channels = $this->getChannels();
        $bindings = $this->getBindings();
        $messages = [];
        $added = 0;
        $failed = false;

        $telegram = $channels['telegram'];
        if ($telegram instanceof TelegramChannel && $telegram->isReady()) {
            $updates = $telegram->fetchUpdates((int) $this->getConfigValue('telegramOffset'));
            if (!$updates['ok']) {
                $failed = true;
                $messages[] = sprintf(gettext('Telegram did not return the new chats: %s'), $updates['error']);
            } else {
                foreach ($updates['chats'] as $nickname => $chatId) {
                    if (($bindings['telegram'][$nickname] ?? '') !== $chatId) {
                        $added++;
                    }
                    $bindings['telegram'][$nickname] = $chatId;
                }
                $this->setConfigValue('telegramOffset', (string) $updates['offset']);
                $messages[] = $updates['chats'] === []
                    ? gettext('Telegram: no new chats, nobody has started the bot since the last check.')
                    : sprintf(gettext('Telegram: %d chat(s) linked to a person card.'), count($updates['chats']));
            }
        }

        $vk = $channels['vk'];
        if ($vk instanceof VkChannel && $vk->isReady()) {
            $resolved = 0;
            $unknown = 0;
            foreach ($rows as $row) {
                $raw = (string) ($row['values']['vk'] ?? '');
                $nickname = $raw === '' ? null : $vk->key($raw);
                if ($nickname === null || isset($bindings['vk'][$nickname])) {
                    continue;
                }
                $id = $vk->resolve($raw);
                if ($id === null) {
                    $unknown++;
                    continue;
                }
                $bindings['vk'][$nickname] = $id;
                $resolved++;
                $added++;
            }
            if ($unknown > 0) {
                $failed = true;
                $messages[] = sprintf(gettext('VKontakte did not find %d screen name(s) on the cart cards.'), $unknown);
            }
            $messages[] = $resolved === 0
                ? gettext('VKontakte: every screen name on the cart cards is already known.')
                : sprintf(gettext('VKontakte: %d screen name(s) resolved to a numeric id.'), $resolved);
        }

        $this->setConfigValue('bindings', (string) json_encode($bindings, JSON_UNESCAPED_UNICODE));

        if ($messages === []) {
            return [
                'ok' => false,
                'message' => gettext('Set the Telegram or VKontakte token to link the chats people wrote from.'),
                'added' => 0,
            ];
        }

        return ['ok' => !$failed, 'message' => implode(' ', $messages), 'added' => $added];
    }
}
