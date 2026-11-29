/* Class report entries (school/report-entries/index.php): absent = opened − present worked out live, wrong values in red,
   ratings move to the next box as soon as 1–5 is typed, Enter / arrows move between students, a warning before leaving unsaved work. */
(() => {
    "use strict";
    const form = document.querySelector("[data-report-entries]");
    if (!form) return;
    const cells = Array.from(form.querySelectorAll("[data-re-cell]"));
    const opened = form.querySelector("[data-re-opened]");
    const whole = (v) => (/^\d{1,3}$/.test(v.trim()) ? Number(v.trim()) : null);
    let dirty = false;

    function checkAttendance() {
        const o = opened ? whole(opened.value) : null;
        if (opened) opened.classList.toggle("is-bad", opened.value.trim() !== "" && (o === null || o > 366));
        form.querySelectorAll("[data-re-present]").forEach((input) => {
            const p = whole(input.value);
            const bad = input.value.trim() !== "" && (p === null || p > 366 || (o !== null && p > o));
            input.classList.toggle("is-bad", bad);
            input.title = bad ? (o !== null && p !== null && p > o ? `More than the ${o} times the school opened` : "Type a whole number") : "";
            const out = input.closest("[data-sc-row]").querySelector("[data-re-absent]");
            out.textContent = !bad && o !== null && p !== null ? String(o - p) : "—";
        });
    }

    function checkRating(input) {
        const v = input.value.trim();
        const bad = v !== "" && !/^[1-5]$/.test(v);
        input.classList.toggle("is-bad", bad);
        input.title = bad ? "Use 1 to 5" : "";
        return !bad;
    }

    if (opened) opened.addEventListener("input", () => { dirty = true; checkAttendance(); });
    form.querySelectorAll("[data-re-present]").forEach((i) => i.addEventListener("input", () => { dirty = true; checkAttendance(); }));
    checkAttendance();

    form.querySelectorAll("[data-re-rate]").forEach((input) => {
        checkRating(input);
        input.addEventListener("focus", () => input.select());
        input.addEventListener("input", () => {
            dirty = true;
            if (checkRating(input) && input.value.trim() !== "") {
                const next = cells[cells.indexOf(input) + 1]; // along the row, then on to the next student
                if (next) next.focus();
            }
        });
    });
    form.querySelectorAll("textarea").forEach((t) => t.addEventListener("input", () => { dirty = true; }));

    // Enter / ↓ / ↑: same column, next or previous student.
    const columnOf = (input) => cells.filter((c) => c.name.replace(/\[\d+\]/, "") === input.name.replace(/\[\d+\]/, ""));
    form.addEventListener("keydown", (e) => {
        const input = e.target.closest("[data-re-cell]");
        if (!input || !["Enter", "ArrowDown", "ArrowUp"].includes(e.key)) return;
        e.preventDefault();
        const col = columnOf(input);
        const next = col[col.indexOf(input) + (e.key === "ArrowUp" ? -1 : 1)];
        if (next) next.focus();
    });

    let submitting = false;
    document.addEventListener("submit", (e) => {
        if (e.target !== form) return;
        checkAttendance();
        const bad = form.querySelector(".is-bad");
        if (bad) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const note = form.querySelector("[data-re-summary]");
            if (note) { note.textContent = "Fix the boxes in red first."; note.classList.add("is-error"); }
            bad.focus();
            return;
        }
        submitting = true;
    }, true);
    window.addEventListener("beforeunload", (e) => {
        if (dirty && !submitting) { e.preventDefault(); e.returnValue = ""; }
    });
})();
