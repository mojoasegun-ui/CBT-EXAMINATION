/* Results > Assessment: switch between the simple CA/Exam split and the school's own columns; presets, add/remove
   columns and a live total that must reach 100 before saving. */
(() => {
    "use strict";
    const form = document.querySelector("[data-scheme-form]");
    if (!form) return;
    const $ = (s, r = form) => r.querySelector(s);
    const $$ = (s, r = form) => Array.from(r.querySelectorAll(s));
    const rows = () => $$("[data-scheme-row]");
    const visible = () => rows().filter((r) => !r.classList.contains("hidden"));
    const own = () => $('[data-scheme-mode][value="1"]').checked;
    const total = $("[data-scheme-total]");

    function refresh() {
        $("[data-scheme-simple]").classList.toggle("hidden", own());
        $("[data-scheme-own]").classList.toggle("hidden", !own());
        const sum = visible().reduce((s, r) => s + (parseInt($("[data-scheme-max]", r).value, 10) || 0), 0);
        total.textContent = `Total: ${sum} of 100` + (sum === 100 ? " ✓" : sum < 100 ? ` · add ${100 - sum}` : ` · ${sum - 100} too many`);
        total.classList.toggle("is-ok", sum === 100);
        total.classList.toggle("is-bad", sum !== 100);
        $("[data-scheme-add]").disabled = visible().length >= rows().length;
    }

    function clear(row) {
        $$("input:not([type=checkbox])", row).forEach((i) => { i.value = ""; }); // includes the hidden key
        $("input[type=checkbox]", row).checked = false;
        row.classList.add("hidden");
    }

    $$("[data-scheme-mode]").forEach((r) => r.addEventListener("change", refresh));
    form.addEventListener("input", refresh);
    $("[data-scheme-add]").addEventListener("click", () => {
        const next = rows().find((r) => r.classList.contains("hidden"));
        if (!next) return;
        next.classList.remove("hidden");
        $("[data-scheme-label]", next).focus();
        refresh();
    });
    form.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-scheme-remove]");
        if (!btn) return;
        if (visible().length <= 1) return; // keep at least one column
        clear(btn.closest("[data-scheme-row]"));
        refresh();
    });
    $$("[data-scheme-preset]").forEach((btn) => btn.addEventListener("click", () => {
        const cols = JSON.parse(btn.dataset.schemePreset);
        rows().forEach((row, i) => {
            const c = cols[i];
            if (!c) { clear(row); return; }
            row.classList.remove("hidden");
            const label = $("[data-scheme-label]", row);
            // A row that changes meaning (e.g. "Exam" becomes "3rd CA") must not keep the old column's key, or tests already
            // tagged with that column would silently move. Same name: same key, so tagged tests stay put.
            if (label.value.trim().toLowerCase() !== c[0].toLowerCase()) $('input[type=hidden]', row).value = "";
            label.value = c[0];
            $("[data-scheme-max]", row).value = c[1];
            $("input[type=checkbox]", row).checked = i === cols.length - 1;
        });
        $$("[data-scheme-preset]").forEach((b) => b.classList.toggle("is-on", b === btn));
        refresh();
    }));

    // Never leave the page with a wrong total: point at it instead (capture phase, before "submit once").
    document.addEventListener("submit", (e) => {
        if (e.target !== form || !own()) return;
        const sum = visible().reduce((s, r) => s + (parseInt($("[data-scheme-max]", r).value, 10) || 0), 0);
        const unnamed = visible().some((r) => $("[data-scheme-label]", r).value.trim().length < 2);
        if (sum !== 100 || unnamed) {
            e.preventDefault();
            e.stopImmediatePropagation();
            total.textContent = unnamed ? "Give every column a name." : `The columns add up to ${sum}; they must add up to 100.`;
            total.classList.add("is-bad");
            total.scrollIntoView({ behavior: "smooth", block: "center" });
        }
    }, true);
    refresh();
})();
