<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * The result of one delivery attempt, as the page reports it back to the sender.
 */
final class SendOutcome
{
    /** The channel accepted the message. */
    public const SENT = 'sent';

    /** The recipient exists but closed the chat to the bot. */
    public const BLOCKED = 'blocked';

    /** The address cannot be used for delivery. */
    public const INVALID = 'invalid-target';

    /** The channel rejected the message for any other reason. */
    public const FAILED = 'failed';

    private function __construct(
        public readonly string $status,
        public readonly string $detail = ''
    ) {
    }

    public static function sent(): self
    {
        return new self(self::SENT);
    }

    public static function blocked(string $detail = ''): self
    {
        return new self(self::BLOCKED, $detail);
    }

    public static function invalid(string $detail = ''): self
    {
        return new self(self::INVALID, $detail);
    }

    public static function failed(string $detail = ''): self
    {
        return new self(self::FAILED, $detail);
    }

    public function isSent(): bool
    {
        return $this->status === self::SENT;
    }
}
