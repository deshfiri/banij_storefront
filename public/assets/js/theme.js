// The storefront is light only. Nothing a visitor or their system prefers can change that:
// the page is marked light, and a "dark" choice saved by an earlier version is forgotten.
// It also marks the page as scripted (`js`), so parts that only fold with script (the
// footer link lists on a phone) stay open when script is off.
(function () {
    document.documentElement.setAttribute('data-theme', 'light');
    document.documentElement.classList.add('js');

    try {
        window.localStorage.removeItem('theme');
    } catch (error) {
        // Storage blocked: nothing was saved, nothing to forget.
    }
})();
