/*
 * Equivalente di javascript_config.php / javascript_translations.php del vecchio tracker:
 * le variabili globali usate da common.js, lette dagli attributi data-* di <html>
 * (niente script inline: la Content-Security-Policy li vieta).
 */
(function () {
    'use strict';
    var data = document.documentElement.dataset;
    window.config = {
        collapse_settings_cookie: 'TRACKER_COLLAPSE_SETTINGS',
        cookie_path: data.cookiePath || '/',
        cookie_domain: '',
        cookie_samesite: 'Lax',
        session_expiry_warning_seconds: data.sessionWarning || '0',
        session_keepalive_url: data.keepaliveUrl || '',
        note_draft_autosave_interval_ms: 2000,
        note_draft_retention_hours: 24 * 7,
        note_draft_max_bytes: 65535
    };
    // Testi degli script nella lingua della pagina (layouts/head.blade.php), con il testo italiano come chiave.
    var meta = document.querySelector('meta[name="translations"]');
    var texts = meta ? JSON.parse(meta.content) : {};
    window.translate = function (text) { return texts[text] || text; };
    window.translations = { loading: window.translate('Caricamento…') };
}());
