<?php

namespace ChurchCRM\Plugins\Messenger;

use ChurchCRM\model\ChurchCRM\PersonCustomMasterQuery;
use ChurchCRM\model\ChurchCRM\PersonCustomQuery;
use ChurchCRM\model\ChurchCRM\PersonQuery;

/**
 * Reads the people of the cart together with the identifier each of them has for
 * each channel.
 *
 * The identifiers are the social profile columns of the person card: per_Telegram,
 * per_Max and per_VK. An install whose person model has no such columns reads the
 * person custom fields "Telegram ID", "MAX ID" and "VK ID" instead; custom field
 * columns are added per install as cN, so they are read as virtual columns, the same
 * way CustomFieldService does.
 */
final class RecipientResolver
{
    public const TELEGRAM_FIELD = 'Telegram ID';
    public const MAX_FIELD = 'MAX ID';
    public const VK_FIELD = 'VK ID';

    /** Person card columns, keyed by channel. */
    private const NATIVE_GETTERS = [
        'telegram' => 'getTelegram',
        'max' => 'getMax',
        'vk' => 'getVK',
    ];

    /** Custom fields, keyed by channel, for installs without the person card columns. */
    private const CUSTOM_FIELDS = [
        'telegram' => self::TELEGRAM_FIELD,
        'max' => self::MAX_FIELD,
        'vk' => self::VK_FIELD,
    ];

    /** Hard cap per request: larger lists belong to a mailing-list tool. */
    public const MAX_RECIPIENTS = 100;

    /**
     * @param int[] $personIds
     *
     * @return list<array{personId: int, name: string, values: array<string, string>}>
     */
    public function resolve(array $personIds): array
    {
        $ids = $this->normalizeIds($personIds);
        if ($ids === []) {
            return [];
        }

        $people = PersonQuery::create()->filterById($ids)->find();
        $names = [];
        $fromCard = [];
        foreach ($people as $person) {
            $personId = (int) $person->getId();
            $names[$personId] = $person->getFullName();
            foreach (self::NATIVE_GETTERS as $channelId => $getter) {
                if (method_exists($person, $getter)) {
                    $fromCard[$personId][$channelId] = trim((string) $person->$getter());
                }
            }
        }

        $columnByChannel = [];
        foreach (self::CUSTOM_FIELDS as $channelId => $fieldName) {
            $column = $this->column($fieldName);
            if ($column !== null) {
                $columnByChannel[$channelId] = $column;
            }
        }

        $stored = $this->valuesByPerson($ids, $columnByChannel);

        $rows = [];
        foreach ($ids as $personId) {
            if (!isset($names[$personId])) {
                continue;
            }
            $values = [];
            foreach (array_keys(self::CUSTOM_FIELDS) as $channelId) {
                $onCard = $fromCard[$personId][$channelId] ?? '';
                if ($onCard !== '') {
                    $values[$channelId] = $onCard;
                    continue;
                }
                $column = $columnByChannel[$channelId] ?? null;
                $values[$channelId] = $column === null ? '' : trim((string) ($stored[$personId][$column] ?? ''));
            }
            $rows[] = [
                'personId' => $personId,
                'name' => $names[$personId],
                'values' => $values,
            ];
            if (count($rows) >= self::MAX_RECIPIENTS) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Custom fields this install still needs: a channel that nobody in the cart has a
     * value for and that has no custom field yet.
     *
     * @param list<array{personId: int, name: string, values: array<string, string>}> $rows
     *
     * @return list<string>
     */
    public function missingFields(array $rows): array
    {
        $missing = [];
        foreach (self::CUSTOM_FIELDS as $channelId => $fieldName) {
            if ($this->column($fieldName) !== null) {
                continue;
            }
            foreach ($rows as $row) {
                if (trim((string) ($row['values'][$channelId] ?? '')) !== '') {
                    continue 2;
                }
            }
            $missing[] = $fieldName;
        }

        return $missing;
    }

    /**
     * The column of a person custom field, or null when the field was not created yet.
     */
    private function column(string $fieldName): ?string
    {
        $field = PersonCustomMasterQuery::create()->filterByName($fieldName)->findOne();
        if ($field === null) {
            return null;
        }

        $column = (string) $field->getId();

        return preg_match('/^c\d{1,3}$/', $column) === 1 ? $column : null;
    }

    /**
     * @param int[]                     $ids
     * @param array<string, string>     $columnByChannel channel id => custom field column
     *
     * @return array<int, array<string, string>> person id => column => value
     */
    private function valuesByPerson(array $ids, array $columnByChannel): array
    {
        if ($columnByChannel === []) {
            return [];
        }

        $query = PersonCustomQuery::create()->filterByPerId($ids);
        foreach (array_unique(array_values($columnByChannel)) as $column) {
            $query->addAsColumn($column, $column);
        }

        $stored = [];
        foreach ($query->find() as $row) {
            $values = [];
            foreach (array_unique(array_values($columnByChannel)) as $column) {
                $values[$column] = (string) $row->getVirtualColumn($column);
            }
            $stored[(int) $row->getPerId()] = $values;
        }

        return $stored;
    }

    /**
     * @param int[] $ids
     *
     * @return int[]
     */
    private function normalizeIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $id) {
            $int = (int) $id;
            if ($int > 0 && !in_array($int, $clean, true)) {
                $clean[] = $int;
            }
        }

        return $clean;
    }
}
