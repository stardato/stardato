// PHP <-> Web Components bridge (Fase 4, v2), client half.
//
// Server side (Renderer::$jsonData), a page renders hydration data as:
//   <script type="application/json" id="my-data">{...}</script>
//   <my-widget data-props="my-data"></my-widget>
//
// The custom element reads it once in connectedCallback:
//   const props = window.OmephyProps?.read(this) ?? {};
//
// Reactivity contract (*props down, events up*):
// - Initial state comes from that JSON block (and/or attributes).
// - The element emits bubbling CustomEvents; Datastar consumes them
//   declaratively (`data-on:my-event="$signal = evt.detail.value"`).
// - To push signal state back down, bind the attribute with Datastar
//   (`data-attr:my-attr="$signal"`); `attributeChangedCallback` receives it.
window.OmephyProps = {
    read(element) {
        const id = element?.dataset?.props;
        if (!id) return null;

        const script = document.getElementById(id);
        if (!script) return null;

        try {
            return JSON.parse(script.textContent);
        } catch {
            return null;
        }
    },
};
