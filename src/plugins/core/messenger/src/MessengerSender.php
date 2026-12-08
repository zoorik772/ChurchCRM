<?php

namespace ChurchCRM\Plugins\Messenger;

use ChurchCRM\Plugins\Messenger\Channel\MessengerChannelInterface;
use ChurchCRM\Utils\LoggerUtils;

/**
 * Delivers one text to every selected person on every selected channel and
 * returns one row per attempt, so the page can list who received the message
 * and why the rest did not.
 */
final class MessengerSender
{
    /** Outcomes that mean "this person cannot be reached", not "delivery failed". */
    private const SKIPPED = ['no-address', 'not-linked', 'invalid-target'];

    public function __construct(private readonly MessengerPlugin $plugin)
    {
    }

    /**
     * @param list<array{personId: int, name: string, values: array<string, string>}> $rows
     * @param string[] $channelIds
     *
     * @return array{report: list<array{personId: int, name: string, channel: string, status: string, detail: string}>, summary: array{sent: int, skipped: int, failed: int, attempts: int}}
     */
    public function send(array $rows, array $channelIds, string $text): array
    {
        $channels = $this->plugin->getReadyChannels($channelIds);
        $bindings = $this->plugin->getBindings();

        $report = [];
        $summary = ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'attempts' => 0];

        foreach ($rows as $row) {
            foreach ($channels as $channelId => $channel) {
                $attempt = $this->deliver(
                    $channel,
                    $bindings[$channelId] ?? [],
                    (string) ($row['values'][$channelId] ?? ''),
                    $text
                );

                $bucket = $attempt['status'] === 'sent'
                    ? 'sent'
                    : (in_array($attempt['status'], self::SKIPPED, true) ? 'skipped' : 'failed');
                $summary[$bucket]++;
                $summary['attempts']++;

                $report[] = [
                    'personId' => $row['personId'],
                    'name' => $row['name'],
                    'channel' => $channel->getLabel(),
                    'status' => $attempt['status'],
                    'detail' => $attempt['detail'],
                ];
            }
        }

        LoggerUtils::getAppLogger()->info('Messenger send finished', [
            'plugin' => 'messenger',
            'channels' => array_keys($channels),
            'sent' => $summary['sent'],
            'skipped' => $summary['skipped'],
            'failed' => $summary['failed'],
        ]);

        return ['report' => $report, 'summary' => $summary];
    }

    /**
     * What a person's identifier means for one channel: either a platform id to
     * send to, or the reason the person cannot be reached.
     *
     * @param array<string, string> $known nickname => platform id, as the bot learned it
     *
     * @return array{status: string, target: ?string, detail: string}
     */
    public static function inspect(MessengerChannelInterface $channel, array $known, string $raw): array
    {
        if (trim($raw) === '') {
            return [
                'status' => 'no-address',
                'target' => null,
                'detail' => sprintf(gettext('No %s identifier on the person card'), $channel->getLabel()),
            ];
        }

        $target = $channel->target($raw);
        if ($target !== null) {
            return ['status' => 'ready', 'target' => $target, 'detail' => ''];
        }

        $key = $channel->key($raw);
        if ($key === null) {
            return [
                'status' => 'invalid-target',
                'target' => null,
                'detail' => sprintf(gettext('%s is not a %s identifier'), $raw, $channel->getLabel()),
            ];
        }

        $bound = $known[$key] ?? null;

        return $bound === null
            ? [
                'status' => 'not-linked',
                'target' => null,
                'detail' => sprintf(gettext('%s is not linked to the church bot yet'), $raw),
            ]
            : ['status' => 'ready', 'target' => $bound, 'detail' => ''];
    }

    /**
     * @param array<string, string> $known nickname => platform id, as the bot learned it
     *
     * @return array{status: string, detail: string}
     */
    private function deliver(MessengerChannelInterface $channel, array $known, string $raw, string $text): array
    {
        $resolved = self::inspect($channel, $known, $raw);
        if ($resolved['target'] === null) {
            return ['status' => $resolved['status'], 'detail' => $resolved['detail']];
        }

        // Stay under the platform rate limits (Telegram allows about 30 messages per second).
        usleep(50000);

        $outcome = $channel->send($resolved['target'], $text);

        return ['status' => $outcome->status, 'detail' => $outcome->detail];
    }
}
