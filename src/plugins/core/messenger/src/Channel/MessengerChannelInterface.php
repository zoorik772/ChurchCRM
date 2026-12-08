<?php

namespace ChurchCRM\Plugins\Messenger\Channel;

/**
 * One delivery channel behind the messenger page: it decides what a person's
 * identifier means and posts one private text message to it.
 */
interface MessengerChannelInterface
{
    /** Stable id used by the checkbox, the API payload and the report. */
    public function getId(): string;

    /** Label for the checkbox and the report. */
    public function getLabel(): string;

    /** The bot token is saved, so the channel can send. */
    public function isReady(): bool;

    /** The value itself is a platform id, usable without a lookup. */
    public function target(string $raw): ?string;

    /** The nickname in the value, used to find the chat the bot already knows. */
    public function key(string $raw): ?string;

    /** @param string $target a platform id returned by target() or by the binding lookup */
    public function send(string $target, string $text): SendOutcome;

    /** @return array{success: bool, message: string, details?: array<string, mixed>} */
    public function test(): array;
}
