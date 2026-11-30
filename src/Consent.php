<?php

declare(strict_types=1);

namespace brightdesk\tagconsentbanner;

use Craft;
use craft\helpers\Html;
use craft\helpers\UrlHelper;
use Twig\Markup;
use yii\base\Component;
use yii\web\View;

final class Consent extends Component
{
    private bool $bannerRendered = false;
    private bool $headRendered = false;

    public function head(?string $nonce = null): Markup
    {
        $plugin = Plugin::getInstance();
        if ($this->headRendered || !$plugin->settings->google) {
            return $this->markup('');
        }
        $this->headRendered = true;
        return $this->markup(Html::script(<<<'JS'
window.dataLayer = window.dataLayer || [];
window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
window.gtag('consent', 'default', {
    analytics_storage: 'denied',
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied',
    functionality_storage: 'denied',
    personalization_storage: 'denied',
    security_storage: 'granted'
});
JS, ['nonce' => $nonce]));
    }

    public function banner(): Markup
    {
        $view = Craft::$app->getView();
        if ($this->bannerRendered || $view->getTemplateMode() !== $view::TEMPLATE_MODE_SITE) {
            return $this->markup('');
        }
        $this->bannerRendered = true;
        $plugin = Plugin::getInstance();
        $settings = $plugin->settings;
        $site = Craft::$app->getSites()->getCurrentSite();
        $log = $settings->log;
        $siteTokenParam = Craft::$app->getConfig()->getGeneral()->siteToken;
        $siteToken = $log ? Craft::$app->getSecurity()->hashData((string)$site->id) : null;
        $view->registerAssetBundle(ConsentAssets::class, View::POS_END);

        $config = [
            'cookie' => 'bd_consent_' . $site->uid,
            'version' => $settings->policyVersion,
            'days' => (int)$settings->lifetimeDays,
            'enabled' => $settings->enabled(),
            'google' => $settings->google,
            'logUrl' => $log ? UrlHelper::actionUrl('tag-consent-banner/log/record', [$siteTokenParam => $siteToken]) : null,
            'site' => $site->uid,
        ];

        $style = '';
        foreach (['accent', 'surface', 'text'] as $color) {
            if (preg_match('/^#[a-f0-9]{6}$/iD', $settings->$color)) {
                $style .= "--bd-$color:{$settings->$color};";
            }
        }
        $view->registerCss('#bd-cookie-ui{' . $style . '}');

        return $this->markup($view->renderTemplate('tag-consent-banner/banner', [
            'copy' => $this->copy(),
            'config' => $config,
            'position' => $settings->position === 'top' ? 'top' : 'bottom',
        ], $view::TEMPLATE_MODE_CP));
    }

    public function settingsLink(): Markup
    {
        return $this->markup(Html::button(Html::encode($this->copy()['change']), [
            'type' => 'button', 'data-bd-open' => true, 'aria-haspopup' => 'dialog',
        ]));
    }

    public function script(string $category, string $code, array $options = []): Markup
    {
        if (!in_array($category, Settings::CATEGORIES, true)) {
            throw new \InvalidArgumentException('Use analytics, marketing or preferences for an optional script.');
        }

        $attributes = array_intersect_key($options, array_flip([
            'nonce', 'integrity', 'crossorigin', 'referrerpolicy', 'async', 'nomodule',
        ]));
        if (isset($options['src'])) {
            $attributes['data-consent-src'] = $options['src'];
        }
        if (($options['type'] ?? '') === 'module') {
            $attributes['data-consent-type'] = 'module';
        }
        $attributes['type'] = 'text/plain';
        $attributes['data-consent'] = $category;
        return $this->markup(Html::script(preg_replace('~</script~i', '<\\/script', $code), $attributes));
    }

    public function autoBlock(string $markup): Markup
    {
        $plugin = Plugin::getInstance();
        if (!$plugin->settings->autoBlock) {
            return $this->markup('');
        }
        return $this->markup(Html::script(json_encode($markup, JSON_HEX_TAG | JSON_THROW_ON_ERROR), [
            'type' => 'application/json',
            'data-bd-auto' => true,
        ]));
    }

    private function copy(): array
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->settings;
        $site = Craft::$app->getSites()->getCurrentSite();
        $localized = $settings->siteCopy[$site->uid] ?? [];
        $copy = [];
        foreach (Settings::COPY as $key => $default) {
            $override = $localized[$key] ?? '';
            $global = $settings->copy[$key] ?? '';
            $copy[$key] = trim((string)$override) ?: (trim((string)$global) ?: Craft::t('tag-consent-banner', $default, [], $site->language));
        }
        return $copy;
    }

    private function markup(string $html): Markup
    {
        return new Markup($html, 'UTF-8');
    }
}
