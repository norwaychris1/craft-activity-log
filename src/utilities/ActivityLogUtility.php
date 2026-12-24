<?php

namespace urgesta\activitylog\utilities;

use Craft;
use craft\base\Utility;
use urgesta\activitylog\Plugin;
use urgesta\activitylog\services\Log;

/** The Activity Log page in the control panel (Utilities). */
class ActivityLogUtility extends Utility
{
    public const PER_PAGE = 50;

    public static function displayName(): string
    {
        return Craft::t('urgesta-activity-log', 'Activity Log');
    }

    public static function id(): string
    {
        return 'urgesta-activity-log';
    }

    public static function icon(): ?string
    {
        return dirname(__DIR__) . '/icon-mask.svg';
    }

    public static function contentHtml(): string
    {
        $request = Craft::$app->getRequest();
        $filter = Log::filterFromParams($request->getQueryParams());
        $filter['siteIds'] = Log::visibleSiteIds();
        if (!Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_VIEW)) {
            return '<p class="zilch">' . Craft::t('urgesta-activity-log', 'You do not have permission to see the activity log.') . '</p>';
        }
        $page = max(1, (int)$request->getQueryParam('page', 1));
        $log = Plugin::getInstance()->log;

        return Craft::$app->getView()->renderTemplate('urgesta-activity-log/utility.twig', [
            'rows' => $log->latest(self::PER_PAGE, ($page - 1) * self::PER_PAGE, $filter),
            'total' => $log->count($filter),
            'page' => $page,
            'perPage' => self::PER_PAGE,
            'filter' => $filter,
            'canExport' => Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_EXPORT),
            'settings' => Plugin::getInstance()->getSettings(),
        ]);
    }
}
