import { Controller } from '@hotwired/stimulus';

/*
 * Copies a text to the clipboard and says so on the button for a moment.
 *
 *   <button data-controller="clipboard" data-clipboard-text-value="4.75" data-clipboard-done-value="Copied!"
 *           data-action="clipboard#copy">Copy</button>
 */
export default class extends Controller {
    static values = { text: String, done: String };

    async copy() {
        await navigator.clipboard.writeText(this.textValue);
        const label = this.element.textContent;
        this.element.textContent = this.doneValue || '✓';
        setTimeout(() => { this.element.textContent = label; }, 1500);
    }
}
