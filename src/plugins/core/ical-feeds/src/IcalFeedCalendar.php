<?php

namespace ChurchCRM\Plugins\IcalFeeds;

use ChurchCRM\model\ChurchCRM\Event;
use ChurchCRM\SystemCalendars\SystemCalendar;
use ChurchCRM\Utils\DateTimeUtils;
use ChurchCRM\Utils\LoggerUtils;
use DateTimeImmutable;
use DateTimeZone;
use Propel\Runtime\Collection\ObjectCollection;

/**
 * One configured feed as a read-only system calendar.
 *
 * The ID sits in a band no other plugin calendar uses: core calendars are below
 * 10 and the holiday calendars fill 10000 and up.
 */
final class IcalFeedCalendar implements SystemCalendar
{
    private const ID_OFFSET = 1100000;

    /** A view wider than this is cut, so a crafted range cannot ask for everything. */
    private const MAX_RANGE_SECONDS = 3 * 366 * 86400;

    private ?IcsParser $parser = null;

    public function __construct(
        private readonly FeedDefinition $feed,
        private readonly FeedRepository $repository,
    ) {
    }

    public static function isAvailable(): bool
    {
        return true;
    }

    public function getId(): int
    {
        return self::ID_OFFSET + (int) (crc32('ical-feeds|' . $this->feed->getKey()) & 0xffffffff) % 1000000;
    }

    public function getName(): string
    {
        return $this->feed->getName();
    }

    public function getAccessToken(): bool
    {
        return false;
    }

    public function getBackgroundColor(): string
    {
        return $this->feed->getColor();
    }

    public function getForegroundColor(): string
    {
        $color = $this->feed->getColor();
        $luminance = 0.299 * (int) hexdec(substr($color, 0, 2))
            + 0.587 * (int) hexdec(substr($color, 2, 2))
            + 0.114 * (int) hexdec(substr($color, 4, 2));

        return $luminance > 150 ? '000000' : 'FFFFFF';
    }

    public function getEvents(string $start, string $end): ObjectCollection
    {
        $events = new ObjectCollection();
        $events->setModel(Event::class);

        $timezone = DateTimeUtils::getConfiguredTimezone();
        $rangeStart = self::boundary($start, $timezone);
        $rangeEnd = self::boundary($end, $timezone);
        if ($rangeStart === null || $rangeEnd === null || $rangeEnd <= $rangeStart) {
            return $events;
        }
        if ($rangeEnd->getTimestamp() - $rangeStart->getTimestamp() > self::MAX_RANGE_SECONDS) {
            $rangeEnd = $rangeStart->modify('+3 years');
        }

        $ics = $this->repository->body();
        if ($ics === null) {
            return $events;
        }

        try {
            foreach ($this->parser()->occurrences($ics, $rangeStart, $rangeEnd) as $occurrence) {
                $events->push($this->toEvent($occurrence));
            }
        } catch (\Throwable $e) {
            LoggerUtils::getAppLogger()->warning('ical-feeds: a calendar could not be read', [
                'feed' => $this->feed->getName(),
                'reason' => $e->getMessage(),
            ]);
        }

        return $events;
    }

    public function getEventById(int $_id): ObjectCollection
    {
        $emptySet = new ObjectCollection();
        $emptySet->setModel(Event::class);

        return $emptySet;
    }

    private function parser(): IcsParser
    {
        return $this->parser ??= new IcsParser(DateTimeUtils::getConfiguredTimezone());
    }

    private static function boundary(string $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone($timezone);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * @param array{uid: string, title: string, description: string, allDay: bool, start: string, end: ?string} $occurrence
     */
    private function toEvent(array $occurrence): Event
    {
        $event = new Event();
        $event->setId($this->eventId($occurrence));
        $event->setEditable(false);
        $event->setTitle($occurrence['title']);
        $event->setDesc($occurrence['description']);
        $event->setStart($occurrence['start']);
        if ($occurrence['end'] !== null) {
            $event->setEnd($occurrence['end']);
        }

        return $event;
    }

    /**
     * @param array{uid: string, title: string, description: string, allDay: bool, start: string, end: ?string} $occurrence
     */
    private function eventId(array $occurrence): int
    {
        return (int) (crc32($this->feed->getKey() . '|' . $occurrence['uid'] . '|' . $occurrence['start']) & 0x7fffffff);
    }
}
