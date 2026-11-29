/* Answer-key paper test: tap A–D or type the key; both stay in sync. The typed box (key[A], key[B] …) is the real field.
   Before saving, every visible paper must have an answer for every number; missing numbers are pointed out. */
(() => {
    "use strict";
    const form = document.querySelector("[data-answer-key]");
    if (!form) return;
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const LETTERS = ["A", "B", "C", "D"];
    const MAX = Number($("[data-ak-count]", form).max) || 100;
    const countEl = $("[data-ak-count]", form);
    const summary = $("[data-ak-summary]", form);

    // Same rule as the server (AnswerKeyService::cleanKey), but "?" keeps a place for a number not answered yet.
    const parse = (raw) => String(raw).toUpperCase().replace(/\d+/g, " ").split("").filter((c) => LETTERS.includes(c) || c === "?");
    const count = () => Math.max(1, Math.min(MAX, parseInt(countEl.value, 10) || 1));
    const visible = () => $$("[data-ak-version]", form).filter((v) => !v.classList.contains("hidden"));

    function build(version) {
        const grid = $("[data-ak-grid]", version);
        const quick = $("[data-ak-quick]", version);
        const n = count();
        const answers = parse(quick.value).slice(0, n);
        grid.innerHTML = "";
        for (let i = 0; i < n; i++) {
            const li = document.createElement("li");
            li.className = "ak-row";
            li.dataset.n = String(i + 1);
            li.innerHTML = `<span class="ak-num">${i + 1}</span>` + LETTERS.map((l) =>
                `<button type="button" class="ak-opt" data-l="${l}" aria-pressed="${answers[i] === l}" aria-label="Question ${i + 1}: ${l}">${l}</button>`).join("");
            grid.appendChild(li);
        }
        refresh(version);
    }

    function lettersOf(version) {
        return $$(".ak-row", version).map((row) => ($(".ak-opt[aria-pressed=true]", row) || {}).dataset?.l || "?");
    }

    function write(version) {
        const list = lettersOf(version);
        // Trailing unanswered numbers are left off so the box stays tidy; gaps in the middle show as "?".
        while (list.length && list[list.length - 1] === "?") list.pop();
        $("[data-ak-quick]", version).value = list.join("");
        refresh(version);
    }

    function refresh(version) {
        const list = lettersOf(version);
        const done = list.filter((l) => l !== "?").length;
        const p = $("[data-ak-progress]", version);
        p.textContent = `${done} of ${list.length} answered`;
        p.classList.toggle("is-done", done === list.length);
        $$(".ak-row", version).forEach((row) => row.classList.remove("is-missing"));
        updateSummary();
    }

    function updateSummary() {
        const parts = visible().map((v) => {
            const list = lettersOf(v);
            const done = list.filter((l) => l !== "?").length;
            return `Paper ${v.dataset.akVersion}: ${done}/${list.length}`;
        });
        summary.textContent = parts.join(" · ");
    }

    $$("[data-ak-version]", form).forEach((version) => {
        const quick = $("[data-ak-quick]", version);
        $("[data-ak-grid]", version).addEventListener("click", (e) => {
            const btn = e.target.closest(".ak-opt");
            if (!btn) return;
            const row = btn.closest(".ak-row");
            const on = btn.getAttribute("aria-pressed") === "true";
            $$(".ak-opt", row).forEach((b) => b.setAttribute("aria-pressed", "false"));
            btn.setAttribute("aria-pressed", on ? "false" : "true"); // tap again to clear
            write(version);
        });
        quick.addEventListener("input", () => {
            const answers = parse(quick.value);
            $$(".ak-row", version).forEach((row, i) => $$(".ak-opt", row).forEach((b) => b.setAttribute("aria-pressed", String(answers[i] === b.dataset.l))));
            refresh(version);
        });
        quick.addEventListener("blur", () => { if (quick.value.trim() !== "") write(version); });
        build(version);
    });

    // Number of questions: stepper and typing; existing answers are kept.
    const rebuildAll = () => $$("[data-ak-version]", form).forEach(build);
    countEl.addEventListener("change", () => { countEl.value = count(); rebuildAll(); });
    $("[data-ak-dec]", form)?.addEventListener("click", () => { countEl.value = Math.max(1, count() - 1); rebuildAll(); });
    $("[data-ak-inc]", form)?.addEventListener("click", () => { countEl.value = Math.min(MAX, count() + 1); rebuildAll(); });

    // Versions: show one block per paper.
    $$("[data-ak-versions]", form).forEach((radio) => radio.addEventListener("change", () => {
        const n = Number(radio.value);
        $$("[data-ak-version]", form).forEach((v, i) => v.classList.toggle("hidden", i >= n));
        updateSummary();
    }));

    // Before saving: every visible paper complete. Listens on the document in the capture phase so it runs before the
    // page-wide "submit once" handler, which would otherwise lock the button even when saving is stopped here.
    document.addEventListener("submit", (e) => {
        if (e.target !== form) return;
        const problems = [];
        let first = null;
        visible().forEach((v) => {
            const missing = [];
            $$(".ak-row", v).forEach((row) => {
                const ok = !!$(".ak-opt[aria-pressed=true]", row);
                row.classList.toggle("is-missing", !ok);
                if (!ok) missing.push(row.dataset.n);
            });
            if (missing.length) {
                problems.push(`Paper ${v.dataset.akVersion}: no answer for ${missing.length > 8 ? missing.slice(0, 8).join(", ") + "…" : missing.join(", ")}`);
                first = first || $(".ak-row.is-missing", v);
            }
        });
        if (problems.length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            summary.textContent = problems.join(" · ");
            summary.classList.add("is-error");
            first?.scrollIntoView({ behavior: "smooth", block: "center" });
            $(".ak-opt", first)?.focus({ preventScroll: true });
        } else {
            summary.classList.remove("is-error");
            visible().forEach((v) => { $("[data-ak-quick]", v).value = lettersOf(v).join(""); });
        }
    }, true);
})();
