import { Controller } from '@hotwired/stimulus';

/*
 * Dark/Light-Umschalter.
 *
 * Der initiale Zustand wird bereits im <head> gesetzt (Inline-Script in
 * base.html.twig), damit beim Laden kein helles Aufblitzen entsteht.
 * Dieser Controller synchronisiert nur die UI (Icons, aria) und speichert
 * die Auswahl in localStorage.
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
                // localStorage kann in privaten Modi blockiert sein - dann gilt
                // die Auswahl eben nur für die aktuelle Seite.
            }
        }

        this.element.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        this.element.setAttribute(
            'aria-label',
            isDark ? 'Zum hellen Design wechseln' : 'Zum dunklen Design wechseln',
        );
        this.element.setAttribute(
            'title',
            isDark ? 'Zum hellen Design wechseln' : 'Zum dunklen Design wechseln',
        );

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
