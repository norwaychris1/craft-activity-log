<?php

namespace urgesta\activitylog\services;

use urgesta\activitylog\models\Subject;
use yii\base\Component;

/**
 * Decides what goes in the log and writes it. It knows nothing about Craft's classes: Plugin turns each Craft event
 * into a Subject and calls one of these methods.
 */
class Recorder extends Component
{
    public const ACTIONS = ['created', 'updated', 'deleted', 'deleted-for-good', 'restored', 'moved', 'signed-in', 'signed-out'];
    public const TYPES = ['entry', 'asset', 'category', 'user', 'globalSet'];

    public ?Log $log = null;

    /** @var string[] Kinds of content to log. */
    public array $types = self::TYPES;
    public bool $logValues = false;
    public bool $logIp = false;
    public bool $logSignIns = true;

    /** Optional: who is acting (a user id), and from which address. Set by Plugin; tests set plain values. */
    public ?int $actorId = null;
    public ?string $ip = null;

    private function wants(Subject $s): bool
    {
        return in_array($s->type, $this->types, true) && !$s->isDraft && !$s->isRevision && $s->isCanonical;
    }

    private function write(string $action, Subject $s, array $fields = [], array $values = []): bool
    {
        $this->log->add([
            'action' => $action,
            'type' => $s->type,
            'elementId' => $s->id,
            'siteId' => $s->siteId,
            // A user's label is left empty: the id is enough, and a name or email is personal data the log does not need.
            'label' => $s->type === 'user' ? '' : $s->label,
            'userId' => $this->actorId,
            'fields' => $fields,
            'values' => $this->logValues ? $this->cutValues($values) : [],
            'ip' => $this->logIp ? $this->ip : null,
        ]);

        return true;
    }

    /** @param array<string,mixed> $values */
    private function cutValues(array $values): array
    {
        $out = [];
        foreach ($values as $k => $v) {
            $out[(string)$k] = mb_substr(is_scalar($v) || $v === null ? (string)$v : (json_encode($v, JSON_UNESCAPED_UNICODE) ?: ''), 0, 300);
        }

        return $out;
    }

    /** A save. Bulk saves (resaves, propagation to other sites, imports run from the console) are not logged. */
    public function saved(Subject $s, bool $isNew): bool
    {
        if (!$this->wants($s) || $s->isBulk) {
            return false;
        }

        return $this->write($isNew ? 'created' : 'updated', $s, $isNew ? [] : $s->changed, $isNew ? [] : $s->values);
    }

    /** A delete. $hard is true when the row is gone for good, not just in the trash. */
    public function deleted(Subject $s, bool $hard): bool
    {
        if (!$this->wants($s) || $s->isBulk) {
            return false;
        }

        return $this->write($hard ? 'deleted-for-good' : 'deleted', $s);
    }

    public function restored(Subject $s): bool
    {
        if (!$this->wants($s) || $s->isBulk) {
            return false;
        }

        return $this->write('restored', $s);
    }

    public function moved(Subject $s): bool
    {
        if (!$this->wants($s) || $s->isBulk) {
            return false;
        }

        return $this->write('moved', $s);
    }

    public function signedIn(int $userId): bool
    {
        return $this->session('signed-in', $userId);
    }

    public function signedOut(int $userId): bool
    {
        return $this->session('signed-out', $userId);
    }

    private function session(string $action, int $userId): bool
    {
        if (!$this->logSignIns || $userId <= 0) {
            return false;
        }
        $this->log->add([
            'action' => $action,
            'type' => 'user',
            'elementId' => $userId,
            'siteId' => null,
            'label' => '',
            'userId' => $userId,
            'ip' => $this->logIp ? $this->ip : null,
        ]);

        return true;
    }
}
