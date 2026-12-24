<?php

namespace urgesta\activitylog\widgets;

use Craft;
use craft\base\Widget;
use urgesta\activitylog\Plugin;
use urgesta\activitylog\services\Log;

/** Dashboard widget: the latest rows of the log. */
class RecentActivityWidget extends Widget
{
    public int $limit = 5;

    public static function displayName(): string
    {
        return Craft::t('urgesta-activity-log', 'Recent activity');
    }

    public static function icon(): ?string
    {
        return dirname(__DIR__) . '/icon-mask.svg';
    }

    public static function isSelectable(): bool
    {
        return Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_VIEW);
    }

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['limit'], 'integer', 'min' => 1, 'max' => 20];

        return $rules;
    }

    public function getTitle(): ?string
    {
        return Craft::t('urgesta-activity-log', 'Recent activity');
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('urgesta-activity-log/widget-settings.twig', ['widget' => $this]);
    }

    public function getBodyHtml(): ?string
    {
        if (!Craft::$app->getUser()->checkPermission(Plugin::PERMISSION_VIEW)) {
            return null;
        }

        return Craft::$app->getView()->renderTemplate('urgesta-activity-log/widget.twig', [
            'rows' => Plugin::getInstance()->log->latest(max(1, min(20, $this->limit)), 0, ['siteIds' => Log::visibleSiteIds()]),
        ]);
    }
}
