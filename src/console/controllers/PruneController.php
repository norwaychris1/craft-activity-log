<?php

namespace urgesta\activitylog\console\controllers;

use craft\console\Controller;
use urgesta\activitylog\Plugin;
use yii\console\ExitCode;

/** php craft urgesta-activity-log/prune [--days=N] */
class PruneController extends Controller
{
    /** @var int|null Days to keep. Defaults to the plugin setting. */
    public ?int $days = null;

    public $defaultAction = 'index';

    public function options($actionID): array
    {
        return array_merge(parent::options($actionID), ['days']);
    }

    public function actionIndex(): int
    {
        $plugin = Plugin::getInstance();
        $days = $this->days ?? $plugin->getSettings()->pruneAfterDays;
        if ($days <= 0) {
            $this->stdout("Nothing to do: the days to keep is 0 (keep everything).\n");

            return ExitCode::OK;
        }
        $n = $plugin->log->prune($days);
        $this->stdout("Deleted $n log entries older than $days days.\n");

        return ExitCode::OK;
    }
}
