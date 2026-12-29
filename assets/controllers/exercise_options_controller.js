import { Controller } from '@hotwired/stimulus';

/*
 * Adds and removes option rows for the admin exercise editor.
 * The prototype is rendered by Twig inside a <template> element.
 */
export default class extends Controller {
    static targets = ['collection', 'prototype'];
    static values = { legendTemplate: String, removeLabelTemplate: String };

    connect() {
        this.nextIndex = 0;
        this.renumber();
    }

    add(event) {
        event.preventDefault();
        const index = Date.now().toString() + String(this.nextIndex++);
        const html = this.prototypeTarget.innerHTML.replaceAll('__name__', index);
        this.collectionTarget.insertAdjacentHTML('beforeend', html);
        this.renumber();
    }

    remove(event) {
        event.preventDefault();
        const row = event.currentTarget.closest('[data-exercise-option-row]');

        if (row) {
            row.remove();
            this.renumber();
        }
    }

    renumber() {
        this.collectionTarget.querySelectorAll('[data-exercise-option-row]').forEach((row, index) => {
            const number = String(index + 1);
            const legend = row.querySelector('[data-option-legend]');

            if (legend) {
                legend.textContent = this.legendTemplateValue.replaceAll('__number__', number);
            }

            const removeButton = row.querySelector('[data-option-remove]');

            if (removeButton) {
                removeButton.setAttribute('aria-label', this.removeLabelTemplateValue.replaceAll('__number__', number));
            }
        });
    }
}
