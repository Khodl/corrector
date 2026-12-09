import { Controller } from '@hotwired/stimulus';

/*
 * Adds and removes the entries of a Symfony CollectionType (allow_add / allow_delete).
 *
 *   <div data-controller="form-collection" data-form-collection-prototype-value="{{ form_widget(form.items.vars.prototype)|e('html_attr') }}">
 *       <div data-form-collection-target="list">… entries, each with a remove button …</div>
 *       <button type="button" data-action="form-collection#add">Add</button>
 *   </div>
 */
export default class extends Controller {
    static targets = ['list'];
    static values = { prototype: String, removeLabel: String };

    connect() {
        this.index = this.listTarget.children.length;
        [...this.listTarget.children].forEach((entry) => this.addRemoveButton(entry));
    }

    add() {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = this.prototypeValue.replace(/__name__/g, String(this.index++));
        const entry = wrapper.firstElementChild;
        this.addRemoveButton(entry);
        this.listTarget.appendChild(entry);
        entry.querySelector('input')?.focus();
    }

    addRemoveButton(entry) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm tone-danger';
        button.textContent = this.removeLabelValue || '×';
        button.addEventListener('click', () => entry.remove());
        entry.appendChild(button);
    }
}
