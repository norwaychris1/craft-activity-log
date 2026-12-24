<?php

namespace urgesta\activitylog;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\DeleteElementEvent;
use craft\events\ElementEvent;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\Dashboard;
use craft\services\Elements;
use craft\services\Structures;
use craft\services\UserPermissions;
use craft\services\Utilities;
use craft\web\User as WebUser;
use urgesta\activitylog\models\Settings;
use urgesta\activitylog\services\ElementReader;
use urgesta\activitylog\services\Log;
use urgesta\activitylog\services\Recorder;
use urgesta\activitylog\utilities\ActivityLogUtility;
use urgesta\activitylog\widgets\RecentActivityWidget;
use yii\base\Event;
use yii\web\UserEvent;

/**
 * Activity Log: who saved, deleted, restored or moved content, and who signed in.
 *
 * @property-read Log $log
 * @property-read Recorder $recorder
 * @method Settings getSettings()
 */
class Plugin extends BasePlugin
{
    public string $schemaVersion = '1.0.0';

    public bool $hasCpSettings = true;

    public const PERMISSION_VIEW = 'urgesta-activity-log:viewLog';
    public const PERMISSION_EXPORT = 'urgesta-activity-log:exportLog';

    private const PRUNE_CACHE_KEY = 'urgesta-activity-log-pruned';

    public static function config(): array
    {
        return [
            'components' => [
                'log' => ['class' => Log::class],
                'recorder' => ['class' => Recorder::class],
            ],
        ];
    }

    public function init(): void
    {
        parent::init();

        $s = $this->getSettings();
        $this->recorder->log = $this->log;
        $this->recorder->types = $s->types;
        $this->recorder->logValues = $s->logValues;
        $this->recorder->logIp = $s->logIp;
        $this->recorder->logSignIns = $s->logSignIns;

        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, static function (RegisterComponentTypesEvent $e) {
            $e->types[] = ActivityLogUtility::class;
        });

        Event::on(Dashboard::class, Dashboard::EVENT_REGISTER_WIDGET_TYPES, static function (RegisterComponentTypesEvent $e) {
            $e->types[] = RecentActivityWidget::class;
        });

        Event::on(UserPermissions::class, UserPermissions::EVENT_REGISTER_PERMISSIONS, static function (RegisterUserPermissionsEvent $e) {
            $e->permissions[] = [
                'heading' => Craft::t('urgesta-activity-log', 'Activity Log'),
                'permissions' => [
                    self::PERMISSION_VIEW => ['label' => Craft::t('urgesta-activity-log', 'See the activity log')],
                    self::PERMISSION_EXPORT => ['label' => Craft::t('urgesta-activity-log', 'Download the activity log as CSV')],
                ],
            ];
        });

        Event::on(Elements::class, Elements::EVENT_AFTER_SAVE_ELEMENT, function (ElementEvent $e) {
            $this->guard(fn() => $this->withSubject($e->element, fn($subject) => $this->recorder->saved($subject, $e->isNew)));
        });
        Event::on(Elements::class, Elements::EVENT_AFTER_DELETE_ELEMENT, function (ElementEvent $e) {
            $this->guard(fn() => $this->withSubject($e->element, fn($subject) => $this->recorder->deleted($subject, (bool)$e->element->hardDelete), false));
        });
        Event::on(Elements::class, Elements::EVENT_AFTER_RESTORE_ELEMENT, function (ElementEvent $e) {
            $this->guard(fn() => $this->withSubject($e->element, fn($subject) => $this->recorder->restored($subject), false));
        });

        // Craft 5.9 renamed the move event; both are covered, and only one of them fires on a given version.
        $moveEvent = defined(Structures::class . '::EVENT_AFTER_UPDATE_ELEMENT') ? Structures::EVENT_AFTER_UPDATE_ELEMENT : Structures::EVENT_AFTER_MOVE_ELEMENT;
        Event::on(Structures::class, $moveEvent, function (ElementEvent $e) {
            $this->guard(fn() => $this->withSubject($e->element, fn($subject) => $this->recorder->moved($subject), false));
        });

        Event::on(WebUser::class, WebUser::EVENT_AFTER_LOGIN, function (UserEvent $e) {
            $this->guard(fn() => $this->withActor($e->identity?->id, fn() => $this->recorder->signedIn((int)$e->identity?->id)));
        });
        Event::on(WebUser::class, WebUser::EVENT_AFTER_LOGOUT, function (UserEvent $e) {
            $this->guard(fn() => $this->withActor($e->identity?->id, fn() => $this->recorder->signedOut((int)$e->identity?->id)));
        });
    }

    /**
     * The log must never break a save, a delete or a sign-in. Any error inside it is written to Craft's own log and dropped.
     */
    private function guard(callable $fn): void
    {
        try {
            $fn();
            $this->maybePrune();
        } catch (\Throwable $e) {
            Craft::warning('Activity Log could not write an entry: ' . $e->getMessage(), __METHOD__);
        }
    }

    private function withSubject(\craft\base\ElementInterface $element, callable $fn, bool $withDirty = true): void
    {
        $subject = ElementReader::read($element, $this->getSettings()->logValues && $withDirty);
        if ($subject === null) {
            return;
        }
        if (!$withDirty) {
            $subject->changed = [];
            $subject->values = [];
        }
        $this->withActor(null, fn() => $fn($subject));
    }

    private function withActor(?int $fallbackUserId, callable $fn): void
    {
        $request = Craft::$app->getRequest();
        $this->recorder->actorId = $request->getIsConsoleRequest() ? null : (Craft::$app->getUser()->getId() ?: $fallbackUserId);
        $this->recorder->ip = $request->getIsConsoleRequest() ? null : $request->getUserIP();
        $fn();
    }

    /** Runs the age-based clean-up at most once a day, on the first write of the day. */
    private function maybePrune(): void
    {
        $days = $this->getSettings()->pruneAfterDays;
        $today = gmdate('Y-m-d');
        $cache = Craft::$app->getCache();
        if (Log::pruneDue($days, $cache->get(self::PRUNE_CACHE_KEY) ?: null, $today)) {
            $cache->set(self::PRUNE_CACHE_KEY, $today, 172800);
            $this->log->prune($days);
        }
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('urgesta-activity-log/settings.twig', [
            'settings' => $this->getSettings(),
            'types' => Recorder::TYPES,
            'overrides' => Craft::$app->getConfig()->getConfigFromFile($this->handle),
        ]);
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }
}
