import { Controller } from '@hotwired/stimulus';

/*
 * Asks for confirmation before submitting a form (e.g. publishing content).
 */
export default class extends Controller {
    static values = { message: String };

    confirm(event) {
        if (!window.confirm(this.messageValue || '')) {
            event.preventDefault();
        }
    }
}
