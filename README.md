# Keep optional tags on hold with a cookie consent banner for Craft CMS

Tag Consent Banner by BrightDesk Apps is a Craft CMS 5 plugin. Use a Twig helper or an inert HTML script to make optional tags wait until the visitor grants the matching category.

## Install

1. Run `composer require brightdesk/tag-consent-banner`, then `php craft plugin/install tag-consent-banner`.
2. Open Settings > Plugins > Tag Consent Banner. Set the consent lifetime, Policy version, and appearance. Necessary is always on. Visitors can choose analytics, marketing, and preferences.
3. Add `{{ craft.tagConsent.head() }}` near the top of `<head>` before any Google tags. Add `{{ craft.tagConsent.banner() }}` before `endBody()` and `{{ craft.tagConsent.settingsLink() }}` in the footer. The Craft layout must call `head()` and `endBody()`.

## Gate scripts by category

Place the gated loader before the gated configuration. Initialize the Google command queue before calling `config`.

```twig
{{ craft.tagConsent.script('analytics', '', {src: 'https://www.googletagmanager.com/gtag/js?id=G-EXAMPLE'}) }}
{% set gaConfig %}
window.dataLayer = window.dataLayer || [];
window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
gtag('js', new Date());
gtag('config', 'G-EXAMPLE');
{% endset %}
{{ craft.tagConsent.script('analytics', gaConfig) }}
```

The Twig script helper expects JavaScript source. Pass only trusted source.

For an HTML loader, use an inert script in place of the Twig loader above. Put it before the gated configuration.

```html
<script type="text/plain" data-consent="analytics" data-consent-src="https://www.googletagmanager.com/gtag/js?id=G-EXAMPLE"></script>
```

## Pricing and features

US$39 one-time per site (one Craft installation), including the first year of updates. Updates cost US$19/year after that. Craft offers a free trial on eligible development and staging environments. [Craft trial guidance](https://craftcms.com/docs/5.x/extend/plugin-store)

Get a cookie consent banner with granular category preferences, appearance and consent settings, manual script gating, Basic Google Consent Mode v2, known-tag matching within supplied markup, consent logging with CSV export and retention controls, and text overrides by Craft site and language with a shared fallback.

### Google Consent Mode v2

Enable **Google Consent Mode v2** in plugin settings. The plugin uses Basic Consent Mode. All optional signals default to denied before the Google loader. Analytics maps to `analytics_storage`. Marketing maps to `ad_storage`, `ad_user_data`, and `ad_personalization`.

Keep the Google loader inside gated markup. Gate a GA4-only loader on analytics. A Google Tag Manager container can hold tags from multiple categories. The default GTM matcher requires both analytics and marketing. Configure consent checks inside GTM for the tags in the container.

### Match known tags

Enable **Match known tags** and pass a block of trusted markup to the helper.

```twig
{% set tracking %}
  <script src="https://connect.facebook.net/en_US/fbevents.js"></script>
{% endset %}
{{ craft.tagConsent.autoBlock(tracking) }}
```

The helper recognizes common loader URLs or inline bootstraps for GA4, GTM, Meta Pixel, Hotjar, Microsoft Clarity, LinkedIn Insight, and TikTok. Only recognized scripts are released. Use manual gating for other scripts. Matching is limited to the supplied block. It does not scan the site or block external embeds, `noscript` pixels, dynamic scripts, or preloads outside that block.

### Site text

In the plugin settings, open **Site text**, select the Craft site and language, then enter the text override. The plugin uses the shared text when no override is set.

## Verify and troubleshoot

Use the browser's Network pane to check requests before a choice, after a category grant, and after withdrawal. Withdrawal updates consent signals and reloads the page if active scripts need to stop. Existing third-party cookies may remain.

### How do I ask visitors to choose again?

Change Policy version in the plugin settings.

### Why does a tag still load?

Check for a copy outside gated markup, including in shared layouts and third-party embeds.

### What data is stored or sent?

When **Record consent choices** is on, the plugin stores the browser's choice, site, timestamp, policy version, and a keyed rotating IP hash in the site database. It stores no raw IP. The hash is pseudonymous. Open **Tag Consent Banner** in Craft’s control panel to review choices and export CSV. Craft garbage collection removes records outside the configured retention window.

The plugin sends consent records only to your site and uses no SaaS or telemetry. Tags may send data to their providers after consent.
