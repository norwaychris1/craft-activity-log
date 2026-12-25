<?php

namespace urgesta\activitylog\services;

use DateTimeImmutable;
use DateTimeZone;
use yii\base\Component;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

/** Stores and reads the log rows. One row per action. */
class Log extends Component
{
    public const TABLE = '{{%urgesta_activitylog_entries}}';

    /** Bytes a TEXT column holds on MySQL and MariaDB. Strict mode refuses a longer value, and the whole row is lost. */
    public const MAX_TEXT_BYTES = 65535;

    /** Added at the end of a value that was cut to fit. */
    public const CUT_MARK = '…';

    /** Optional database connection. Defaults to Craft's. Set by tests. */
    public ?Connection $connection = null;

    /** Optional clock override ("Y-m-d H:i:s", UTC). Set by tests. */
    public ?string $now = null;

    public function getDb(): Connection
    {
        return $this->connection ?? \Craft::$app->getDb();
    }

    public function now(): string
    {
        return $this->now ?? (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /**
     * @param array{action:string,type:string,elementId?:?int,siteId?:?int,label?:string,userId?:?int,fields?:string[],values?:array<string,string>,ip?:?string} $row
     */
    public function add(array $row): void
    {
        $fields = array_values(array_unique(array_map('strval', $row['fields'] ?? [])));
        $values = $row['values'] ?? [];

        $this->getDb()->createCommand()->insert(self::TABLE, [
            'dateCreated' => $this->now(),
            'action' => mb_substr((string)$row['action'], 0, 32),
            'type' => mb_substr((string)$row['type'], 0, 32),
            'elementId' => $row['elementId'] ?? null,
            'siteId' => $row['siteId'] ?? null,
            'label' => mb_substr((string)($row['label'] ?? ''), 0, 255),
            'userId' => $row['userId'] ?? null,
            'fields' => $fields ? self::fitList($fields) : null,
            'vals' => $values ? self::fitValues($values) : null,
            'ip' => $row['ip'] ?? null,
        ])->execute();
    }

    private static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '';
    }

    /**
     * JSON for the "vals" column that is never longer than the column, counted in bytes (an emoji is four bytes, and
     * a quote or a line break is two once escaped). Every value is cut at a character boundary, by the same
     * number of characters, until the row fits, and a cut value ends in "…". All field names are kept.
     *
     * @param array<string,string> $values
     */
    public static function fitValues(array $values, int $max = self::MAX_TEXT_BYTES): string
    {
        $json = self::encode($values);
        if (strlen($json) <= $max) {
            return $json;
        }
        $limit = max(array_map('mb_strlen', $values));
        while (strlen($json) > $max && $limit > 1) {
            $limit = max(1, min($limit - 1, intdiv($limit * 3, 4)));
            $cut = [];
            foreach ($values as $k => $v) {
                $cut[$k] = mb_strlen($v) > $limit ? mb_substr($v, 0, $limit - 1) . self::CUT_MARK : $v;
            }
            $json = self::encode($cut);
        }
        // So many fields that even one character each does not fit: keep the first ones.
        while (strlen($json) > $max && count($cut ?? $values) > 1) {
            $cut = $cut ?? $values;
            array_pop($cut);
            $json = self::encode($cut);
        }

        return $json;
    }

    /**
     * JSON list of field names that fits the "fields" column. A list too long is cut after the last name that fits,
     * and "…" is added as the final entry.
     *
     * @param string[] $names
     */
    public static function fitList(array $names, int $max = self::MAX_TEXT_BYTES): string
    {
        $json = self::encode($names);
        if (strlen($json) <= $max) {
            return $json;
        }
        while (strlen($json) > $max && count($names) > 1) {
            array_pop($names);
            $json = self::encode([...$names, self::CUT_MARK]);
        }

        return $json;
    }

    private function query(array $filter): Query
    {
        $q = (new Query())->from(self::TABLE);
        foreach (['action', 'type'] as $k) {
            if (!empty($filter[$k])) {
                $q->andWhere([$k => (string)$filter[$k]]);
            }
        }
        if (!empty($filter['userId'])) {
            $q->andWhere(['userId' => (int)$filter['userId']]);
        }
        // Rows of a site the signed-in user has no access to are left out (null means no limit: admins, one site, console).
        if (isset($filter['siteIds']) && is_array($filter['siteIds'])) {
            $q->andWhere(['or', ['siteId' => null], ['siteId' => array_map('intval', $filter['siteIds'])]]);
        }
        if (!empty($filter['elementId'])) {
            $q->andWhere(['elementId' => (int)$filter['elementId']]);
        }
        if (isset($filter['search']) && trim((string)$filter['search']) !== '') {
            // Plain substring match on the title or a changed field name. Yii escapes % and _ in the typed text.
            // LOWER() on both sides, because Craft's PostgreSQL builder writes a case-sensitive LIKE.
            $term = mb_strtolower(trim((string)$filter['search']));
            $q->andWhere(['or', ['like', new Expression('LOWER([[label]])'), $term], ['like', new Expression('LOWER([[fields]])'), $term]]);
        }
        if (self::validDay($filter['from'] ?? null)) {
            $q->andWhere(['>=', 'dateCreated', $filter['from'] . ' 00:00:00']);
        }
        if (self::validDay($filter['to'] ?? null)) {
            $q->andWhere(['<=', 'dateCreated', $filter['to'] . ' 23:59:59']);
        }

        return $q;
    }

    /**
     * Reads the filters from a query string, keeping only values the log understands.
     *
     * @return array{action:string,type:string,userId:int,search:string,from:string,to:string}
     */
    public static function filterFromParams(array $p): array
    {
        $day = static fn($v) => self::validDay($v) ? (string)$v : '';
        $str = static fn($v) => is_string($v) ? $v : '';

        return [
            // The query key is "what", not "action": Craft reads a query key called "action" as the name of a controller action.
            'action' => in_array($p['what'] ?? '', Recorder::ACTIONS, true) ? $p['what'] : '',
            'type' => in_array($p['type'] ?? '', Recorder::TYPES, true) ? $p['type'] : '',
            'userId' => max(0, (int)($p['userId'] ?? 0)),
            'search' => mb_substr(trim($str($p['search'] ?? '')), 0, 100),
            'from' => $day($p['from'] ?? ''),
            'to' => $day($p['to'] ?? ''),
        ];
    }

    /**
     * The site ids the signed-in user may see log rows for, or null when there is no limit.
     * Craft's own rule: an admin, or an install with one site, sees every site; anyone else needs "Edit site" for it.
     *
     * @return int[]|null
     */
    public static function visibleSiteIds(): ?array
    {
        $app = \Craft::$app;
        $user = $app->getUser()->getIdentity();
        if ($user === null || $user->admin || !$app->getIsMultiSite()) {
            return null;
        }
        $ids = [];
        foreach ($app->getSites()->getAllSites() as $site) {
            if ($user->can('editSite:' . $site->uid)) {
                $ids[] = (int)$site->id;
            }
        }

        return $ids;
    }

    /** True for a real calendar day written as YYYY-MM-DD. */
    public static function validDay(mixed $v): bool
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return false;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);

        return $d !== false && $d->format('Y-m-d') === $v;
    }

    /** Newest first. Filters: action, type, userId, elementId. */
    public function latest(int $limit = 50, int $offset = 0, array $filter = []): array
    {
        $rows = $this->query($filter)->orderBy(['dateCreated' => SORT_DESC, 'id' => SORT_DESC])
            ->limit(max(1, min(500, $limit)))->offset(max(0, $offset))->all($this->getDb());

        foreach ($rows as &$r) {
            $r['fields'] = $r['fields'] ? (json_decode($r['fields'], true) ?: []) : [];
            $r['vals'] = $r['vals'] ? (json_decode($r['vals'], true) ?: []) : [];
        }

        return $rows;
    }

    /**
     * Every matching row, newest first, read in batches so a big log does not fill memory. For the CSV export.
     *
     * @return \Generator<int,array>
     */
    public function each(array $filter = [], int $cap = 100000): \Generator
    {
        $n = 0;
        foreach ($this->query($filter)->orderBy(['dateCreated' => SORT_DESC, 'id' => SORT_DESC])->limit($cap)->batch(500, $this->getDb()) as $batch) {
            foreach ($batch as $r) {
                $r['fields'] = $r['fields'] ? (json_decode($r['fields'], true) ?: []) : [];
                $r['vals'] = $r['vals'] ? (json_decode($r['vals'], true) ?: []) : [];
                yield $n++ => $r;
            }
        }
    }

    public function count(array $filter = []): int
    {
        return (int)$this->query($filter)->count('*', $this->getDb());
    }

    /** Deletes rows older than $days days. 0 does nothing. Returns how many went. */
    public function prune(int $days): int
    {
        if ($days <= 0) {
            return 0;
        }
        $cut = (new DateTimeImmutable($this->now(), new DateTimeZone('UTC')))->modify('-' . $days . ' days')->format('Y-m-d H:i:s');

        return $this->getDb()->createCommand()->delete(self::TABLE, ['<', 'dateCreated', $cut])->execute();
    }

    /** True when a prune should run today: pruning is on, and it has not run on this day yet. */
    public static function pruneDue(int $days, ?string $lastDay, string $today): bool
    {
        return $days > 0 && $lastDay !== $today;
    }
}
