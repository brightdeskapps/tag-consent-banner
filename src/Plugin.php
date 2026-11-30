<?php

declare(strict_types=1);

namespace brightdesk\tagconsentbanner;

use Craft;
use craft\base\Model;
use craft\base\Plugin as BasePlugin;
use craft\events\RegisterUrlRulesEvent;
use craft\services\Gc;
use craft\web\UrlManager;
use craft\web\twig\variables\CraftVariable;
use yii\base\Event;

final class Plugin extends BasePlugin
{
    public const TABLE = '{{%tagconsent_log}}';

    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = true;

    public function init(): void
    {
        parent::init();

        Event::on(Gc::class, Gc::EVENT_RUN, function (): void {
            Craft::$app->getDb()->createCommand()->delete(self::TABLE, [
                '<', 'recordedAt', gmdate('Y-m-d H:i:s', time() - (int)$this->settings->retentionDays * 86400),
            ])->execute();
        });

        if (!Craft::$app->getRequest()->getIsConsoleRequest()) {
            Event::on(CraftVariable::class, CraftVariable::EVENT_INIT, static function (Event $event): void {
                $event->sender->set('tagConsent', Consent::class);
            });
            Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, static function (RegisterUrlRulesEvent $event): void {
                $event->rules['tag-consent-banner'] = 'tag-consent-banner/log/index';
                $event->rules['tag-consent-banner/export'] = 'tag-consent-banner/log/export';
            });
        }
    }

    public function getCpNavItem(): ?array
    {
        if (!Craft::$app->getUser()->getIsAdmin()) {
            return null;
        }
        return parent::getCpNavItem();
    }

    protected function createSettingsModel(): ?Model
    {
        return new Settings();
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('tag-consent-banner/settings', [
            'settings' => $this->getSettings(),
            'sites' => Craft::$app->getSites()->getAllSites(),
            'defaults' => Settings::COPY,
        ]);
    }
}
