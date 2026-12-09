<?php

namespace ChurchCRM\Plugins\IcalFeeds;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;

/**
 * Expands an ICS calendar into single events inside a date range.
 *
 * sabre/vobject does the recurrence work: RRULE, RDATE, EXDATE, RECURRENCE-ID
 * overrides and VTIMEZONE. Two limits keep an endless rule from holding a page
 * request: one series is expanded at most MAX_OCCURRENCES times, and an all-day
 * event is cut into one entry per day because the calendar API renders a
 * multi-day all-day event only when it arrives as single days.
 */
final class IcsParser
{
    private const MAX_OCCURRENCES = 1000;
    private const MAX_SERIES = 5000;
    private const MAX_ALL_DAY_SPAN_DAYS = 366;

    /** How far before the requested range a still-running event may have started. */
    private const LOOKBACK = 'P2D';

    public function __construct(private readonly DateTimeZone $displayTimezone)
    {
    }

    /**
     * `start` and `end` are `Y-m-d` for an all-day entry and `Y-m-d H:i:s` in the
     * display timezone otherwise.
     *
     * @return array<int, array{uid: string, title: string, description: string, allDay: bool, start: string, end: ?string}>
     */
    public function occurrences(string $ics, DateTimeImmutable $rangeStart, DateTimeImmutable $rangeEnd): array
    {
        $calendar = Reader::read($ics);
        if (!$calendar instanceof VCalendar) {
            return [];
        }

        $series = [];
        foreach ($calendar->select('VEVENT') as $event) {
            $uid = isset($event->UID) ? trim((string) $event->UID) : '';
            if ($uid === '') {
                continue;   // a recurrence cannot be grouped or overridden without a UID
            }
            $series[$uid][] = $event;
            if (count($series) >= self::MAX_SERIES) {
                break;
            }
        }

        $from = $rangeStart->setTimezone($this->displayTimezone)->sub(new DateInterval(self::LOOKBACK));

        $occurrences = [];
        foreach ($series as $uid => $events) {
            foreach ($this->expandSeries((string) $uid, $events, $from, $rangeEnd) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * @param VEvent[] $events every VEVENT of one UID, overrides included
     *
     * @return array<int, array{uid: string, title: string, description: string, allDay: bool, start: string, end: ?string}>
     */
    private function expandSeries(string $uid, array $events, DateTimeImmutable $from, DateTimeImmutable $rangeEnd): array
    {
        try {
            $iterator = new EventIterator($events, null, $this->displayTimezone);
            $iterator->fastForward($from);
        } catch (\Throwable $e) {
            return [];   // nothing in range, or a rule sabre cannot read
        }

        $occurrences = [];
        $seen = 0;
        while ($iterator->valid() && $seen < self::MAX_OCCURRENCES) {
            $start = $iterator->getDtStart();
            if ($start === null || $start->getTimestamp() >= $rangeEnd->getTimestamp()) {
                break;
            }

            $end = $iterator->getDtEnd();
            $event = $iterator->getEventObject();
            $seen++;
            $iterator->next();

            if ($this->isCancelled($event)) {
                continue;
            }

            foreach ($this->toOccurrences($uid, $event, $start, $end, $rangeEnd) as $occurrence) {
                $occurrences[] = $occurrence;
            }
        }

        return $occurrences;
    }

    /**
     * @return array<int, array{uid: string, title: string, description: string, allDay: bool, start: string, end: ?string}>
     */
    private function toOccurrences(string $uid, VEvent $event, DateTimeImmutable $start, ?DateTimeImmutable $end, DateTimeImmutable $rangeEnd): array
    {
        $title = $this->text($event, 'SUMMARY');
        if ($title === '') {
            $title = gettext('Untitled event');
        }
        $description = $this->text($event, 'DESCRIPTION');

        if ($event->DTSTART->hasTime()) {
            $startLocal = $start->setTimezone($this->displayTimezone);
            $endLocal = $end === null ? $startLocal : $end->setTimezone($this->displayTimezone);
            if ($endLocal < $startLocal) {
                $endLocal = $startLocal;
            }

            return [[
                'uid' => $uid,
                'title' => $title,
                'description' => $description,
                'allDay' => false,
                'start' => $startLocal->format('Y-m-d H:i:s'),
                'end' => $endLocal->format('Y-m-d H:i:s'),
            ]];
        }

        // A DATE value is midnight in the display timezone, so its date needs no conversion.
        $firstDay = $start;
        $lastDay = $end === null ? $firstDay : $end->modify('-1 day');   // DTEND is the day after the last day
        if ($lastDay < $firstDay) {
            $lastDay = $firstDay;
        }

        $occurrences = [];
        for ($day = $firstDay, $span = 0; $day <= $lastDay && $span < self::MAX_ALL_DAY_SPAN_DAYS; $day = $day->modify('+1 day'), $span++) {
            if ($day->getTimestamp() >= $rangeEnd->getTimestamp()) {
                break;
            }
            $occurrences[] = [
                'uid' => $uid . '|' . $day->format('Y-m-d'),
                'title' => $title,
                'description' => $description,
                'allDay' => true,
                'start' => $day->format('Y-m-d'),
                'end' => null,
            ];
        }

        return $occurrences;
    }

    private function isCancelled(VEvent $event): bool
    {
        return isset($event->STATUS) && strtoupper(trim((string) $event->STATUS)) === 'CANCELLED';
    }

    private function text(VEvent $event, string $name): string
    {
        if (!isset($event->{$name})) {
            return '';
        }

        return trim((string) $event->{$name});
    }
}
