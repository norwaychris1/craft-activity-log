<?php

namespace urgesta\activitylog\controllers;

use craft\web\Controller;
use urgesta\activitylog\Plugin;
use urgesta\activitylog\services\Csv;
use urgesta\activitylog\services\Log;
use yii\web\Response;

/** Downloads the log as a CSV file. Control panel only, and only for people who may export it. */
class ExportController extends Controller
{
    protected array|bool|int $allowAnonymous = false;

    public function actionCsv(): Response
    {
        $this->requirePermission(Plugin::PERMISSION_EXPORT);
        $this->requireCpRequest();

        $plugin = Plugin::getInstance();
        $s = $plugin->getSettings();
        $filter = Log::filterFromParams($this->request->getQueryParams());
        $filter['siteIds'] = Log::visibleSiteIds();
        $rows = $plugin->log->each($filter);
        $name = 'activity-log-' . gmdate('Y-m-d') . '.csv';

        return $this->response->sendStreamAsFile(self::stream(Csv::build($rows, (bool)$s->logValues, (bool)$s->logIp)), $name, [
            'mimeType' => 'text/csv',
        ]);
    }

    /** @param iterable<string> $chunks @return resource */
    private static function stream(iterable $chunks)
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ($chunks as $c) {
            fwrite($h, $c);
        }
        rewind($h);

        return $h;
    }
}
