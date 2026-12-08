<?php

declare(strict_types=1);

/**
 * Optional Google Analytics 4 / Google Ads loader.
 *
 * Nothing is printed unless an ID is configured, so a development checkout
 * never phones home. When ANALYTICS_CONSENT_REQUIRED is on, gtag is held back
 * until the visitor accepts and the choice is remembered in localStorage.
 *
 * @var App\Core\View $view
 */

$gaId = trim((string) app()->config('analytics.ga_id', ''));
$adsId = trim((string) app()->config('analytics.ads_id', ''));
$consentRequired = (bool) app()->config('analytics.consent_required', true);

// Reject anything that is not a GA4 measurement ID or an Ads conversion ID.
$gaId = preg_match('/^G-[A-Z0-9]{4,20}$/i', $gaId) === 1 ? strtoupper($gaId) : '';
$adsId = preg_match('/^AW-[0-9]{6,20}$/i', $adsId) === 1 ? strtoupper($adsId) : '';

if ($gaId === '' && $adsId === '') {
    return;
}

$primaryId = $gaId !== '' ? $gaId : $adsId;
$nonce = (string) ($cspNonce ?? App\Core\App::cspNonce());
?>
<?php if ($consentRequired): ?>
    <div id="analytics-consent" hidden class="fixed inset-x-0 bottom-0 z-[9998] border-t border-brand-100 bg-white/95 px-4 py-4 shadow-card backdrop-blur">
        <div class="mx-auto flex max-w-5xl flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm leading-relaxed text-ink-700">
                We use privacy-friendly analytics and, when ads are running, conversion measurement to see which plans people
                actually open. You can decline and keep browsing - nothing changes about ordering.
                <a href="<?= e(route('privacy')) ?>" class="font-bold text-brand-700 underline decoration-accent-400 decoration-2 underline-offset-4">Read the privacy policy</a>.
            </p>
            <div class="flex shrink-0 items-center gap-2">
                <button type="button" data-analytics-decline class="rounded-brand border border-brand-200 bg-white px-4 py-2 text-sm font-bold text-ink-400 transition-colors hover:text-brand-700">Decline</button>
                <button type="button" data-analytics-accept class="rounded-brand bg-brand-600 px-4 py-2 text-sm font-black text-white transition-colors hover:bg-brand-700">Accept analytics</button>
            </div>
        </div>
    </div>
<?php endif; ?>

<script nonce="<?= e($nonce) ?>">
    (function () {
        var gaId = <?= json_encode($gaId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var adsId = <?= json_encode($adsId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var primaryId = <?= json_encode($primaryId, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var consentRequired = <?= $consentRequired ? 'true' : 'false' ?>;
        var storageKey = 'dexxozzbd-analytics-consent';
        var loaded = false;

        // Events raised before consent is granted wait here; they only ever
        // reach Google after the visitor accepts (or when consent is off).
        window.dzbQueue = window.dzbQueue || [];
        window.dzbEvent = function (name, params) {
            if (window.gtag) {
                window.gtag('event', name, params);
            } else {
                window.dzbQueue.push([name, params]);
            }
        };

        function rememberedChoice() {
            try {
                return window.localStorage.getItem(storageKey);
            } catch (error) {
                return null;
            }
        }

        function remember(choice) {
            try {
                window.localStorage.setItem(storageKey, choice);
            } catch (error) {
                // Storage can be disabled; the page still works without it.
            }
        }

        function loadAnalytics() {
            if (loaded) {
                return;
            }
            loaded = true;

            window.dataLayer = window.dataLayer || [];
            window.gtag = function () {
                window.dataLayer.push(arguments);
            };

            window.gtag('js', new Date());
            // Nothing loads before this point, so consent is already established
            // for visitors who reach here (accepted, or consent not required).
            // Ad measurement is granted so Google Ads conversions count;
            // personalised advertising stays off.
            window.gtag('consent', 'default', {
                ad_storage: 'granted',
                ad_user_data: 'granted',
                ad_personalization: 'denied',
                analytics_storage: 'granted'
            });

            if (gaId) {
                window.gtag('config', gaId, { anonymize_ip: true });
            }

            if (adsId) {
                window.gtag('config', adsId, { allow_enhanced_conversions: true });
            }

            // Flush anything raised while consent was still pending.
            (window.dzbQueue || []).forEach(function (event) {
                window.gtag('event', event[0], event[1]);
            });
            window.dzbQueue = [];

            var script = document.createElement('script');
            script.async = true;
            script.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(primaryId);
            document.head.appendChild(script);
        }

        var banner = document.getElementById('analytics-consent');
        var choice = rememberedChoice();

        if (!consentRequired || choice === 'granted') {
            loadAnalytics();
        } else if (choice !== 'denied' && banner) {
            banner.hidden = false;

            var accept = banner.querySelector('[data-analytics-accept]');
            var decline = banner.querySelector('[data-analytics-decline]');

            if (accept) {
                accept.addEventListener('click', function () {
                    remember('granted');
                    banner.hidden = true;
                    loadAnalytics();
                });
            }

            if (decline) {
                decline.addEventListener('click', function () {
                    remember('denied');
                    banner.hidden = true;
                });
            }
        }
    })();
</script>
