<?php

namespace urgesta\activitylog\models;

/**
 * What the log needs to know about a thing that changed, read from a Craft element by ElementReader.
 * Plain values only, so the rules in Recorder can be tested without a Craft install.
 */
class Subject
{
    /**
     * @param string $type one of Recorder::TYPES
     * @param string[] $changed handles and names of the fields that changed (names only)
     * @param array<string,string> $values new values by field handle, used only when the owner turns values on
     */
    public function __construct(
        public string $type,
        public int $id,
        public int $siteId = 1,
        public string $label = '',
        public bool $isDraft = false,
        public bool $isRevision = false,
        public bool $isCanonical = true,
        public bool $isBulk = false,
        public array $changed = [],
        public array $values = [],
    ) {
    }
}
