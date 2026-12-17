import { Controller } from '@hotwired/stimulus';

/*
 * Light/dark mode toggle.
 *
 * The initial state is applied early in <head> (inline script in base.html.twig)
 * so there is no flash of the light theme on load. This controller only syncs
 * the UI (icons, labels) and persists the choice in localStorage.
 * Labels describe the action and come from data attributes rendered via translations.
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

        this.element.querySelectorAll('[data-theme-icon]').forEach((icon) => {
            const iconTheme = icon.getAttribute('data-theme-icon');
            icon.classList.toggle('hidden', iconTheme !== theme);
        });
    }

    readStoredTheme() {
        try {
            return window.localStorage.getItem(this.storageKeyValue);
        } catch (error) {
            return null;
        }
    }
}
