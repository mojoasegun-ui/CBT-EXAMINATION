/* Add many questions (bank/quick.php): 5 cards to start and "add 5 more" up to 20, Enter jumps to the next box (Shift+Enter
   for a new line in a question), each card says whether it is ready, the save bar counts them, and finishing the last
   visible card opens the next ones. Without JavaScript every card simply shows. */
(() => {
    "use strict";
    const form = document.querySelector("[data-quick-form]");
    if (!form) return;
    form.classList.add("is-ready");
    const cards = Array.from(form.querySelectorAll("[data-quick-card]"));
    const more = form.querySelector("[data-quick-more]");
    const summary = form.querySelector("[data-quick-summary]");
    const later = () => cards.filter((c) => c.hasAttribute("data-later"));
    const visible = () => cards.filter((c) => !c.hasAttribute("data-later"));

    function reveal(n) {
        later().slice(0, n).forEach((c) => { c.removeAttribute("data-later"); c.classList.add("qk-in"); });
        if (more) more.hidden = later().length === 0;
    }

    function state(card) {
        const val = (sel) => (card.querySelector(sel)?.value || "").trim();
        const body = val("textarea");
        const opts = ["a", "b", "c", "d"].map((l) => val(`input[name$="[${l}]"]`));
        const picked = card.querySelector('input[type="radio"]:checked');
        const typed = body !== "" || opts.some((o) => o !== "");
        let msg = "";
        let cls = "";
        if (typed) {
            if (body.length < 5) { msg = "Type the question"; cls = "is-warn"; }
            else if (!opts[0] || !opts[1]) { msg = "Add options A and B"; cls = "is-warn"; }
            else if (!picked) { msg = "Tap the correct letter"; cls = "is-warn"; }
            else if (!opts["ABCD".indexOf(picked.value)]) { msg = "The correct option is empty"; cls = "is-warn"; }
            else { msg = "Ready ✓"; cls = "is-ok"; }
        }
        card.classList.remove("is-ok", "is-warn");
        if (cls) card.classList.add(cls);
        if (!card.classList.contains("is-bad") || typed) card.querySelector("[data-quick-state]").textContent = msg;
        if (cls) card.classList.remove("is-bad");
        return cls;
    }

    function refresh() {
        const states = cards.map(state);
        const ready = states.filter((s) => s === "is-ok").length;
        const waiting = states.filter((s) => s === "is-warn").length;
        summary.textContent = ready === 0 && waiting === 0 ? "Fill in a question, its options and tap the correct letter."
            : `${ready} question${ready === 1 ? "" : "s"} ready to save${waiting ? ` · ${waiting} not finished` : ""}`;
        summary.classList.toggle("is-error", waiting > 0 && ready === 0);
        const shown = visible();
        const last = shown[shown.length - 1];
        if (last && state(last) === "is-ok" && later().length) reveal(1); // open the next card as soon as the last one is done
    }

    if (more) {
        more.hidden = later().length === 0;
        more.addEventListener("click", () => { reveal(5); });
    }
    form.addEventListener("input", refresh);
    form.addEventListener("change", refresh);

    // Enter moves on: question -> option A -> B -> C -> D -> next question. Shift+Enter keeps a new line in a question.
    const order = () => Array.from(form.querySelectorAll("[data-quick-input]")).filter((el) => !el.closest("[data-later]"));
    form.addEventListener("keydown", (e) => {
        const el = e.target.closest("[data-quick-input]");
        if (!el || e.key !== "Enter" || e.shiftKey) return;
        e.preventDefault();
        let list = order();
        if (list.indexOf(el) === list.length - 1 && later().length) { reveal(1); list = order(); }
        const next = list[list.indexOf(el) + 1];
        if (next) next.focus();
    });

    // Letters are radio buttons inside labels; make a tap on a selected letter feel deliberate.
    form.addEventListener("click", (e) => {
        const letter = e.target.closest(".qk-letter");
        if (letter) letter.closest(".qk-opt")?.querySelector("input.input")?.focus({ preventScroll: true });
    });

    document.addEventListener("submit", (e) => {
        if (e.target !== form) return;
        if (!cards.some((c) => c.classList.contains("is-ok"))) {
            e.preventDefault();
            e.stopImmediatePropagation();
            summary.textContent = "Nothing to save yet: finish at least one question.";
            summary.classList.add("is-error");
        }
    }, true);
    refresh();
})();
