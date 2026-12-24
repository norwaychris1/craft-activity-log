<?php

namespace urgesta\activitylog\models;

use craft\base\Model;
use urgesta\activitylog\services\Recorder;

class Settings extends Model
{
    /** Keep the new value of each changed field (cut to 300 characters). Off by default: the log then holds field names only. */
    public bool $logValues = false;

    /** Keep the IP address of the person acting. Off by default. */
    public bool $logIp = false;

    /** Delete log rows older than this many days. 0 keeps them for ever. */
    public int $pruneAfterDays = 365;

    /** @var string[] The kinds of content to log. */
    public array $types = Recorder::TYPES;

    /** Log sign-ins and sign-outs. */
    public bool $logSignIns = true;

    protected function defineRules(): array
    {
        return [
            [['logValues', 'logIp', 'logSignIns'], 'boolean'],
            [['pruneAfterDays'], 'integer', 'min' => 0, 'max' => 3650],
            [['types'], function ($attribute) {
                $v = $this->$attribute;
                if (!is_array($v) || array_diff($v, Recorder::TYPES)) {
                    $this->addError($attribute, 'Choose from: ' . implode(', ', Recorder::TYPES) . '.');
                }
            }],
        ];
    }

    public function setAttributes($values, $safeOnly = true): void
    {
        // The settings form posts a checkbox group as an array, or nothing at all when none is ticked.
        if (is_array($values) && array_key_exists('types', $values) && ($values['types'] === '' || $values['types'] === null)) {
            $values['types'] = [];
        }
        parent::setAttributes($values, $safeOnly);
    }
}
