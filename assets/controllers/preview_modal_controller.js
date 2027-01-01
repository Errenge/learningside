import { Controller } from '@hotwired/stimulus';

/*
 * Opens image uploads in a native modal dialog and only loads the preview
 * when the dialog is opened.
 */
export default class extends Controller {
    static targets = ['dialog', 'image'];

    open(event) {
        event.preventDefault();

        if (this.hasImageTarget) {
            const source = this.imageTarget.dataset.src;
            if (source && this.imageTarget.getAttribute('src') !== source) {
                this.imageTarget.src = source;
            }
        }

        if (this.hasDialogTarget && !this.dialogTarget.open) {
            this.dialogTarget.showModal();
        }
    }

    close() {
        if (this.hasDialogTarget && this.dialogTarget.open) {
            this.dialogTarget.close();
        }
    }

    closeOnBackdrop(event) {
        if (event.target === this.dialogTarget) {
            this.close();
        }
    }
}
