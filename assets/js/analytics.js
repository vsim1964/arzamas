/* Public-page counters; the CMS supplies validated IDs via data attributes. */
(function () {
    'use strict';
    var tag = document.currentScript;
    if (!tag || window.__arzamasAnalyticsLoaded) return;
    window.__arzamasAnalyticsLoaded = true;
    function load(src) {
        var script = document.createElement('script');
        script.async = true;
        script.src = src;
        document.head.appendChild(script);
    }
    var ga = tag.dataset.ga || '';
    if (/^G-[A-Z0-9]{1,32}$/.test(ga)) {
        window.dataLayer = window.dataLayer || [];
        window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
        window.gtag('js', new Date());
        window.gtag('config', ga, {allow_google_signals: false, allow_ad_personalization_signals: false});
        load('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(ga));
    }
    var ym = tag.dataset.ym || '';
    if (/^[1-9][0-9]{0,14}$/.test(ym)) {
        window.ym = window.ym || function () { (window.ym.a = window.ym.a || []).push(arguments); };
        window.ym.l = Date.now();
        window.ym(Number(ym), 'init', {clickmap: false, trackLinks: false, accurateTrackBounce: true, webvisor: false});
        load('https://mc.yandex.ru/metrika/tag.js');
    }
}());
