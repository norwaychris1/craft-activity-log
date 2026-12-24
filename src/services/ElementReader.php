<?php

namespace urgesta\activitylog\services;

use craft\base\ElementInterface;
use craft\elements\Asset;
use craft\elements\Category;
use craft\elements\Entry;
use craft\elements\GlobalSet;
use craft\elements\User;
use urgesta\activitylog\models\Subject;

/** Turns a Craft element into a Subject, or null for a kind of element the log does not cover. */
class ElementReader
{
    /** Craft's own bookkeeping attributes: they change on every save and say nothing about the content. */
    private const SKIP_ATTRIBUTES = ['dateUpdated', 'dateCreated', 'dateLastMerged', 'uid', 'siteSettingsId', 'id', 'canonicalId', 'draftId', 'revisionId', 'fieldLayoutId', 'lastSave'];

    public static function typeOf(ElementInterface $e): ?string
    {
        return match (true) {
            $e instanceof Entry => 'entry',
            $e instanceof Asset => 'asset',
            $e instanceof Category => 'category',
            $e instanceof User => 'user',
            $e instanceof GlobalSet => 'globalSet',
            default => null,
        };
    }

    public static function read(ElementInterface $e, bool $withValues = false): ?Subject
    {
        $type = self::typeOf($e);
        if ($type === null || !$e->id) {
            return null;
        }

        $changed = [];
        foreach ($e->getDirtyAttributes() as $a) {
            if (!in_array($a, self::SKIP_ATTRIBUTES, true)) {
                $changed[] = $a;
            }
        }
        foreach ($e->getDirtyFields() as $handle) {
            $changed[] = $handle;
        }
        $changed = array_values(array_unique($changed));

        $values = [];
        if ($withValues) {
            foreach ($changed as $name) {
                try {
                    $v = in_array($name, $e->getDirtyFields(), true) ? $e->getFieldValue($name) : ($e->$name ?? null);
                } catch (\Throwable) {
                    continue;
                }
                $values[$name] = $v instanceof \DateTimeInterface ? $v->format('c') : (is_scalar($v) || $v === null ? $v : (is_object($v) && method_exists($v, '__toString') ? (string)$v : $v));
            }
        }

        // A user's name and email are personal data: only the id is kept (Recorder blanks the label for users too).
        $label = $type === 'user' ? '' : (string)($e->title ?? '');
        if ($type === 'globalSet') {
            $label = (string)($e->name ?? $label);
        }

        return new Subject(
            type: $type,
            id: (int)$e->id,
            siteId: (int)($e->siteId ?? 1),
            label: $label,
            isDraft: (bool)$e->getIsDraft(),
            isRevision: (bool)$e->getIsRevision(),
            isCanonical: (bool)$e->getIsCanonical(),
            isBulk: (bool)($e->resaving || $e->propagating),
            changed: $changed,
            values: $values,
        );
    }
}
