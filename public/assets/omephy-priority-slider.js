// <omephy-priority-slider>: 60 FPS island, props down / events up.
// The server renders a real <input type="range"> inside the element, so the
// control still submits natively with JavaScript disabled (progressive
// enhancement). With JS it only enhances that input: it mirrors the value in
// the <output> label and emits `priority-change` CustomEvents that Datastar
// consumes via data-on:priority-change. data-ignore-morph (set in PHP)
// protects it from Datastar morphing resetting its internal state.
const PRIORITY_LABELS = { 1: 'Low', 2: 'Low', 3: 'Normal', 4: 'High', 5: 'High' };

class OmephyPrioritySlider extends HTMLElement {
    static get observedAttributes() {
        return ['value', 'label'];
    }

    constructor() {
        super();
        this._abort = null;
        this._inputEl = null;
        this._outputEl = null;
        this._onInput = (event) => {
            const value = this._clamp(Number(event.target.value));
            event.target.value = String(value);
            this._render(value);
            this.dispatchEvent(new CustomEvent('priority-change', {
                detail: { value, label: PRIORITY_LABELS[value] },
                bubbles: true,
            }));
        };
    }

    connectedCallback() {
        this._inputEl = this.querySelector('input[type="range"]');
        this._outputEl = this.querySelector('output');
        this._render(this._clamp(Number(this.getAttribute('value') ?? this._inputEl?.value ?? 3)));

        this._abort?.abort();
        this._abort = new AbortController();
        this._inputEl?.addEventListener('input', this._onInput, { signal: this._abort.signal });
    }

    disconnectedCallback() {
        this._abort?.abort();
        this._abort = null;
    }

    attributeChangedCallback(name, oldValue, newValue) {
        if (name !== 'value' || oldValue === newValue) return;
        // Props down: reflect the new value without emitting an event.
        this._render(this._clamp(Number(newValue)));
    }

    _clamp(value) {
        if (!Number.isFinite(value)) return 3;
        return Math.min(5, Math.max(1, Math.round(value)));
    }

    _render(value) {
        if (this._inputEl && this._inputEl.value !== String(value)) {
            this._inputEl.value = String(value);
        }
        if (this._outputEl) {
            this._outputEl.textContent = `${PRIORITY_LABELS[value]} (${value})`;
        }
    }
}

if (!customElements.get('omephy-priority-slider')) {
    customElements.define('omephy-priority-slider', OmephyPrioritySlider);
}
