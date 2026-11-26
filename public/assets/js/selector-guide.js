"use strict";
/*
 * Guided practice selector: shows where the student is (Exam -> Subject -> Year -> Start), gently scrolls to the next step after
 * each choice (phones especially, where the next step is below the fold), highlights it, and keeps a "Start exam" bar in reach.
 * It only watches the existing selector; all choosing and loading stays in selector.js.
 */
(() => {
    const form = document.querySelector("[data-selector-form]");
    const steps = document.querySelector("[data-guide-steps]");
    if (!form || !steps) return;

    const reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const hint = document.querySelector("[data-guide-hint]");
    const bar = document.querySelector("[data-guide-bar]");
    const pick = document.querySelector("[data-guide-pick]");
    const startButton = form.querySelector("[data-start-button]");
    const subjectGrid = form.querySelector("[data-subjects]");
    const yearStep = form.querySelector("[data-year-step]");
    const yearSelect = form.querySelector("#exam-choice");
    const fieldsets = [...form.querySelectorAll("[data-selector-grid] > fieldset, [data-selector-grid] > div > fieldset")];
    const targets = { 1: fieldsets[0], 2: fieldsets[1], 3: yearStep, 4: startButton };

    const state = { type: "", subject: "", year: "" };

    const setStep = (current) => {
        steps.querySelectorAll("[data-guide-step]").forEach((li) => {
            const n = Number(li.dataset.guideStep);
            li.classList.toggle("is-done", n < current);
            li.classList.toggle("is-current", n === current);
        });
    };
    const say = (text) => { if (hint) hint.textContent = text; };

    /** Scroll to a step only when it is not already comfortably on screen, then highlight it. */
    const bringIntoView = (el, focusEl) => {
        if (!el || el.classList.contains("hidden")) return;
        const r = el.getBoundingClientRect();
        const visible = r.top >= 70 && r.top < window.innerHeight * 0.55;
        if (!visible) el.scrollIntoView({ behavior: reduced ? "auto" : "smooth", block: "start" });
        el.classList.remove("guide-pulse");
        void el.offsetWidth; // restart the animation
        el.classList.add("guide-pulse");
        if (focusEl) window.setTimeout(() => focusEl.focus({ preventScroll: true }), reduced ? 0 : 450);
    };

    const paintBar = () => {
        const ready = Boolean(state.type && state.subject && state.year);
        if (pick) pick.textContent = ready ? `${state.type} · ${state.subject} · ${state.year}` : "";
        if (bar) {
            bar.hidden = !ready;
            document.body.classList.toggle("has-guide-bar", ready);
        }
    };

    // 1 -> 2: an exam type was chosen
    form.querySelectorAll("[data-exam-type]").forEach((button) => button.addEventListener("click", () => {
        state.type = button.textContent.trim();
        state.subject = ""; state.year = "";
        setStep(2);
        say(`Great, ${state.type}. Now pick a subject.`);
        paintBar();
        window.setTimeout(() => bringIntoView(targets[2]), 120);
    }));

    // 2 -> 3: a subject was chosen (buttons are created by selector.js, so listen on the grid)
    subjectGrid?.addEventListener("click", (event) => {
        const button = event.target.closest("[data-subject-slug]");
        if (!button) return;
        state.subject = (button.querySelector("span:nth-child(2)")?.textContent || "").trim();
        state.year = "";
        setStep(3);
        say(`${state.subject}: choose a year below.`);
        paintBar();
        window.setTimeout(() => bringIntoView(targets[3]), 150);
    });

    // When the years have loaded, put the cursor on the year list so one tap opens it.
    if (yearSelect) {
        new MutationObserver(() => {
            if (!yearSelect.disabled && state.subject && !state.year) {
                yearSelect.classList.add("guide-ready");
                bringIntoView(targets[3], yearSelect);
            }
        }).observe(yearSelect, { attributes: true, attributeFilter: ["disabled"] });

        // 3 -> Start: a year was chosen
        yearSelect.addEventListener("change", () => {
            const option = yearSelect.selectedOptions[0];
            state.year = yearSelect.value ? (option?.textContent || "").split("·")[0].replace("practice series", "").trim() : "";
            yearSelect.classList.remove("guide-ready");
            if (!state.year) { setStep(3); paintBar(); return; }
            setStep(4);
            say("All set. Tap Start exam when you are ready.");
            paintBar();
            window.setTimeout(() => bringIntoView(targets[4]), 120);
        });
    }

    // The sticky bar's button does exactly what the page's own Start button does.
    document.querySelector("[data-guide-start]")?.addEventListener("click", () => startButton?.click());

    // Tapping a step in the tracker jumps back to it.
    steps.addEventListener("click", (event) => {
        const go = event.target.closest("[data-guide-go]");
        if (!go) return;
        const n = Number(go.dataset.guideGo);
        bringIntoView(targets[n] && !targets[n].classList.contains("hidden") ? targets[n] : targets[1]);
    });
})();
