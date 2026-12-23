/*
 * Colorazione del codice nei testi formattati (```php …```), con Prism servito
 * in locale da public/vendor/prism. I linguaggi si caricano solo quando servono.
 */
(() => {
    if (!window.Prism) return;

    window.Prism.plugins.autoloader.languages_path = '/vendor/prism/components/';

    const highlight = (root) => {
        root.querySelectorAll('.formatted pre code[class*="language-"]:not([data-highlighted])').forEach((code) => {
            code.setAttribute('data-highlighted', '');
            window.Prism.highlightElement(code);
        });
    };

    const start = () => {
        highlight(document);
        // Note aggiunte o pagine cambiate da Livewire: si colorano i nuovi blocchi.
        new MutationObserver(() => highlight(document)).observe(document.body, { childList: true, subtree: true });
    };

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
