import { Controller } from '@hotwired/stimulus';

/*
 * Light/dark mode toggle.
 *
 * The initial theme is applied early in <head> (inline script in base.html.twig)
 * and the icons are switched purely via CSS (dark:hidden / hidden dark:block),
 * so there is no flash and no mismatch when JavaScript is disabled. This
 * controller only syncs the action label and persists the choice in localStorage.
 */
export default class extends Controller {
    static values = { storageKey: { type: String, default: 'theme' } };

    connect() {
        this.apply(this.currentTheme(), false);
    }

    toggle() {
        this.apply(this.currentTheme() === 'dark' ? 'light' : 'dark', true);
    }

    currentTheme() {
        const stored = this.readStoredTheme();
        if (stored === 'dark' || stored === 'light') {
            return stored;
        }

        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    apply(theme, persist) {
        const isDark = theme === 'dark';

        document.documentElement.classList.toggle('dark', isDark);
        document.documentElement.style.colorScheme = theme;

        if (persist) {
            try {
                window.localStorage.setItem(this.storageKeyValue, theme);
            } catch (error) {
                // localStorage can be blocked (private mode) - then the choice only applies to this page.
            }
        }

        const label = isDark ? this.element.dataset.labelToLight : this.element.dataset.labelToDark;

        if (label) {
            this.element.setAttribute('aria-label', label);
            this.element.setAttribute('title', label);
        }
    }

    readStoredTheme() {
        try {
            return window.localStorage.getItem(this.storageKeyValue);
        } catch (error) {
            return null;
        }
    }
}
