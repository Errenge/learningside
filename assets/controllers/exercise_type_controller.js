import { Controller } from '@hotwired/stimulus';

/*
 * Shows only the fields that belong to the selected exercise type:
 * answer options for multiple choice, sample solution for free text,
 * flashcard hint for flashcards.
 */
export default class extends Controller {
    static targets = ['type', 'options', 'sampleSolution', 'flashcardHint'];

    connect() {
        this.update();
    }

    update() {
        const type = this.typeTarget.value;
        const isMc = type === 'mc_single' || type === 'mc_multiple';
        const isFreetext = type === 'freetext';
        const isFlashcard = type === 'flashcard';

        this.toggleTargets(this.optionsTargets, isMc);
        this.toggleTargets(this.sampleSolutionTargets, isFreetext);
        this.toggleTargets(this.flashcardHintTargets, isFlashcard);
    }

    toggleTargets(targets, visible) {
        targets.forEach((target) => {
            target.hidden = !visible;
            target.classList.toggle('hidden', !visible);

            // Do not submit controls of hidden sections and avoid browser
            // validation errors for fields that are not relevant for the type.
            target.querySelectorAll('input, select, textarea, button').forEach((control) => {
                control.disabled = !visible;
            });
        });
    }
}
