<?php

namespace urgesta\activitylog\services;

/** Turns log rows into CSV text. Pure, so it can be tested without Craft. */
class Csv
{
    public const HEADER = ['time_utc', 'what', 'kind', 'element_id', 'site_id', 'title', 'user_id', 'changed_fields', 'new_values', 'ip'];

    /** A cell that a spreadsheet would read as a formula gets a leading apostrophe. */
    public static function cell(mixed $v): string
    {
        $s = (string)$v;
        if ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false) {
            $s = "'" . $s;
        }

        return $s;
    }

    public static function line(array $cells): string
    {
        $out = [];
        foreach ($cells as $c) {
            $c = self::cell($c);
            $out[] = preg_match('/[",\r\n]/', $c) ? '"' . str_replace('"', '""', $c) . '"' : $c;
        }

        return implode(',', $out) . "\r\n";
    }

    public static function row(array $r, bool $withValues, bool $withIp): string
    {
        $cells = [
            $r['dateCreated'],
            $r['action'],
            $r['type'],
            $r['elementId'] ?? '',
            $r['siteId'] ?? '',
            $r['label'] ?? '',
            $r['userId'] ?? '',
            implode('; ', $r['fields'] ?? []),
        ];
        if ($withValues) {
            $pairs = [];
            foreach (($r['vals'] ?? []) as $k => $v) {
                $pairs[] = $k . '=' . $v;
            }
            $cells[] = implode('; ', $pairs);
        }
        if ($withIp) {
            $cells[] = $r['ip'] ?? '';
        }

        return self::line($cells);
    }

    /** @param iterable<array> $rows */
    public static function build(iterable $rows, bool $withValues, bool $withIp): \Generator
    {
        $head = array_slice(self::HEADER, 0, 8);
        if ($withValues) {
            $head[] = 'new_values';
        }
        if ($withIp) {
            $head[] = 'ip';
        }
        yield self::line($head);
        foreach ($rows as $r) {
            yield self::row($r, $withValues, $withIp);
        }
    }
}
