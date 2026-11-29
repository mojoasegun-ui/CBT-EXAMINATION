/* Score sheet (school/scores/index.php): live row totals, marks above the column maximum flagged, Enter / arrow keys move
   between students, a column pasted from Excel fills down, unsaved changes counted (and a warning before leaving). */
(() => {
    "use strict";

    // Subject picker progress bars (widths set here: inline styles are blocked by the content security policy).
    document.querySelectorAll("[data-sc-width]").forEach((bar) => {
        requestAnimationFrame(() => { bar.style.width = Math.max(0, Math.min(100, Number(bar.dataset.scWidth) || 0)) + "%"; });
    });

    const toggle = document.querySelector("[data-sc-import-toggle]");
    if (toggle) {
        toggle.addEventListener("click", () => {
            const box = document.getElementById(toggle.getAttribute("aria-controls"));
            const show = box.classList.toggle("hidden") === false;
            toggle.setAttribute("aria-expanded", String(show));
            if (show) box.querySelector("input[type=file]")?.focus();
        });
    }

    const form = document.querySelector("[data-score-sheet]");
    if (!form) return;
    const scheme = form.dataset.scheme === "1";
    const inputs = Array.from(form.querySelectorAll(".sc-input"));
    const summary = form.querySelector("[data-sc-summary]");
    const fmt = (n) => String(Math.round(n * 10) / 10);
    const parse = (text) => {
        const t = String(text).trim().replace(",", ".");
        if (t === "") return null;
        return /^\d{1,3}(\.\d+)?$/.test(t) ? Number(t) : NaN;
    };

    function checkInput(input) {
        const v = parse(input.value);
        const max = Number(input.dataset.scMax);
        const bad = Number.isNaN(v) || (v !== null && v > max);
        input.classList.toggle("is-bad", bad);
        input.title = bad ? (Number.isNaN(v) ? "Type a number" : `More than ${max}`) : "";
        input.classList.toggle("is-changed", !bad && input.value.trim().replace(",", ".") !== input.dataset.scSaved);
        return !bad;
    }

    // Same rule as the report card: scheme = columns add up; simple split = CA + Exam, or one of them standing for the whole score.
    function rowTotal(row) {
        const cells = Array.from(row.querySelectorAll("[data-sc-max]")).map((el) => ({
            max: Number(el.dataset.scMax),
            value: el.matches("input") ? parse(el.value) : parse(el.dataset.scValue),
        }));
        const have = cells.filter((c) => c.value !== null && !Number.isNaN(c.value) && c.value <= c.max);
        if (have.length === 0) return null;
        if (scheme || have.length === cells.length) return have.reduce((s, c) => s + c.value, 0);
        return (have[0].value * 100) / have[0].max;
    }

    function refresh(row) {
        const total = rowTotal(row);
        const out = row.querySelector("[data-sc-total]");
        if (out) out.textContent = total === null ? "—" : fmt(total);
    }

    function updateSummary() {
        if (!summary) return;
        const bad = inputs.filter((i) => i.classList.contains("is-bad")).length;
        const changed = inputs.filter((i) => i.classList.contains("is-changed")).length;
        summary.classList.toggle("is-error", bad > 0);
        summary.textContent = bad > 0 ? `${bad} score${bad === 1 ? "" : "s"} to fix (shown in red).`
            : changed > 0 ? `${changed} change${changed === 1 ? "" : "s"} not saved yet.` : "All scores are saved.";
    }

    inputs.forEach((input) => {
        checkInput(input);
        input.addEventListener("input", () => { checkInput(input); refresh(input.closest("[data-sc-row]")); updateSummary(); });
        input.addEventListener("focus", () => input.select());
    });
    updateSummary();

    // Keyboard: Enter / ↓ next student, ↑ previous student, in the same column.
    const columnOf = (input) => inputs.filter((i) => i.dataset.scMax !== undefined && i.name.replace(/^scores\[\d+\]/, "") === input.name.replace(/^scores\[\d+\]/, ""));
    form.addEventListener("keydown", (e) => {
        const input = e.target.closest(".sc-input");
        if (!input || !["Enter", "ArrowDown", "ArrowUp"].includes(e.key)) return;
        e.preventDefault(); // Enter must not submit the sheet half-way
        const col = columnOf(input);
        const next = col[col.indexOf(input) + (e.key === "ArrowUp" ? -1 : 1)];
        if (next) next.focus();
    });

    // A column copied from Excel / Google Sheets: one mark per line, filled down from the box it is pasted into.
    form.addEventListener("paste", (e) => {
        const input = e.target.closest(".sc-input");
        const text = e.clipboardData?.getData("text") ?? "";
        if (!input || !/[\r\n]/.test(text.trim())) return;
        e.preventDefault();
        const lines = text.replace(/\r/g, "").split("\n").map((l) => l.split("\t")[0]);
        while (lines.length && lines[lines.length - 1].trim() === "") lines.pop();
        const col = columnOf(input);
        lines.forEach((value, n) => {
            const target = col[col.indexOf(input) + n];
            if (!target) return;
            target.value = value.trim();
            checkInput(target);
            refresh(target.closest("[data-sc-row]"));
        });
        updateSummary();
    });

    // Never send a sheet with a mark above its maximum; never lose typed marks by leaving the page.
    let submitting = false;
    document.addEventListener("submit", (e) => {
        if (e.target !== form) return;
        const bad = inputs.filter((i) => !checkInput(i));
        if (bad.length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            updateSummary();
            bad[0].focus();
            return;
        }
        submitting = true;
    }, true);
    window.addEventListener("beforeunload", (e) => {
        if (!submitting && inputs.some((i) => i.classList.contains("is-changed"))) {
            e.preventDefault();
            e.returnValue = "";
        }
    });
})();
