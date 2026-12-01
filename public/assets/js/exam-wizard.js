/*
 * Exam wizard: shows the create/edit exam form as four steps and explains each choice in plain words.
 * It only reorganises the existing form; ExamController::persist() still validates everything on the server.
 */
(() => {
    "use strict";
    const form = document.querySelector("form[data-exam-wizard]");
    if (!form) return;

    const $ = (sel, root = form) => root.querySelector(sel);
    const $$ = (sel, root = form) => [...root.querySelectorAll(sel)];
    const json = (s) => { try { return JSON.parse(s || "{}"); } catch { return {}; } };
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
    const plural = (n, word) => `${n} ${n === 1 ? word : (word.endsWith("s") ? word + "es" : word + "s")}`;

    const topics = json(form.dataset.topics);
    const waiting = json(form.dataset.waiting || "{}");
    // Subject names are matched like the database does when it picks questions: ignoring capitals and outer spaces.
    const key = (subject) => String(subject || "").trim().toLowerCase();
    const bank = json(form.dataset.bank);
    const panels = $$("[data-ew-step]");
    const stepButtons = [...document.querySelectorAll("[data-ew-goto]")];
    const nav = $("[data-ew-nav]");
    const total = panels.length;
    let current = 1;

    form.classList.add("js-wizard");
    nav.classList.add("is-ready");

    /* ---------- Step 1: classes ---------- */
    const classBoxes = $$("[data-ew-class]");
    const classTotal = $("[data-ew-class-total]");
    const updateClasses = () => {
        const chosen = classBoxes.filter((b) => b.checked);
        const students = chosen.reduce((sum, b) => sum + Number(b.dataset.count || 0), 0);
        if (classTotal) classTotal.textContent = chosen.length ? `${plural(chosen.length, "class")} chosen · ${plural(students, "student")}` : "";
        const all = $("[data-ew-all-classes]");
        if (all) all.textContent = chosen.length === classBoxes.length && classBoxes.length ? "Clear all" : "Select all";
    };
    classBoxes.forEach((b) => b.addEventListener("change", updateClasses));
    $("[data-ew-all-classes]")?.addEventListener("click", () => {
        const on = !classBoxes.every((b) => b.checked);
        classBoxes.forEach((b) => { b.checked = on; });
        updateClasses();
    });

    const isPaper = () => $("[data-ew-delivery]:checked")?.value === "paper";
    const paperOnly = $("[data-ew-paper-only]");
    const updateDelivery = () => { if (paperOnly) paperOnly.hidden = !isPaper(); };
    $$("[data-ew-delivery]").forEach((r) => r.addEventListener("change", updateDelivery));

    /* ---------- Step 2: subjects (papers) ---------- */
    const paperCards = $$("[data-ew-paper]");
    const activePapers = () => paperCards.filter((c) => !c.classList.contains("hidden"));
    const addPaperBtn = $("[data-ew-add-paper]");

    const paperState = (card) => {
        const subject = $("[data-ew-subject]", card).value;
        const mode = $("[data-ew-mode]:checked", card)?.value || "random";
        const count = Math.max(1, Number($("[data-ew-count]", card).value) || 0);
        const chosenTopics = $("[data-ew-topics-value]", card).value.split(",").map((t) => t.trim()).filter(Boolean);
        const diff = $("[data-ew-diff]:checked", card)?.value || "";
        let available = Number(bank[key(subject)] || 0);
        if (subject && chosenTopics.length && topics[key(subject)]) {
            available = chosenTopics.reduce((sum, t) => sum + Number(topics[key(subject)][t] || 0), 0);
        }
        return { subject, mode, count, chosenTopics, diff, available, waiting: Number(waiting[key(subject)] || 0) };
    };

    const renderTopics = (card) => {
        const { subject } = paperState(card);
        const box = $("[data-ew-topics]", card);
        const wrap = $("[data-ew-topics-wrap]", card);
        const hidden = $("[data-ew-topics-value]", card);
        const list = subject && topics[key(subject)] ? Object.entries(topics[key(subject)]) : [];
        const chosen = new Set(hidden.value.split(",").map((t) => t.trim()).filter(Boolean));
        wrap.hidden = list.length === 0;
        box.innerHTML = list.map(([t, n]) => `<label class="ew-chip"><input type="checkbox" value="${esc(t)}" ${chosen.has(t) ? "checked" : ""}><span>${esc(t)} <small>${n}</small></span></label>`).join("");
        $$("input", box).forEach((cb) => cb.addEventListener("change", () => {
            hidden.value = $$("input:checked", box).map((x) => x.value).join(", ");
            updateBank(card);
        }));
        if (!list.length) hidden.value = "";
    };

    const updateBank = (card) => {
        const s = paperState(card);
        const out = $("[data-ew-bank]", card);
        const write = `${form.dataset.bankUrl}?subject=${encodeURIComponent(s.subject)}`;
        const actions = `<span class="ew-bank__actions"><a href="${esc(write)}" target="_blank" rel="noopener">+ Write ${esc(s.subject)} questions</a>${form.dataset.platformUrl ? `<a href="${esc(form.dataset.platformUrl)}?subject=${encodeURIComponent(s.subject)}" target="_blank" rel="noopener">Copy from the platform bank</a>` : ""}</span>`;
        const scope = s.chosenTopics.length ? ` in ${s.chosenTopics.length === 1 ? "that topic" : "those topics"}` : "";
        const diffNote = s.diff ? ` (some may not be ${s.diff})` : "";
        out.className = "ew-bank";
        if (!s.subject) { out.innerHTML = ""; return; }
        if (s.available === 0) {
            out.classList.add("is-bad");
            out.innerHTML = `<b>No published ${esc(s.subject)} questions${scope} yet.</b> ${s.waiting ? `${s.waiting} ${s.waiting === 1 ? "is" : "are"} waiting for review: approve ${s.waiting === 1 ? "it" : "them"} in the Question bank (Review tab) to use ${s.waiting === 1 ? "it" : "them"} here.` : "Add some to the question bank first (a new tab opens, so you keep this form)."}${actions}`;
        } else if (s.available < s.count) {
            out.classList.add("is-bad");
            out.innerHTML = `<b>Only ${s.available} question${s.available === 1 ? "" : "s"} ready${scope}, but you asked for ${s.count}.</b> ${s.waiting ? `${s.waiting} more ${s.waiting === 1 ? "is" : "are"} waiting for review in the Question bank. Approve them, lower the number, or add more questions.` : "Lower the number or add more questions."}${actions}`;
        } else if (s.mode === "fixed") {
            out.classList.add("is-ok");
            out.innerHTML = `${s.available} questions ready${scope}${diffNote}. After you save, you tick the ${s.count} you want.`;
        } else if (s.available < s.count * 2) {
            out.classList.add("is-warn");
            out.innerHTML = `${s.available} ready${scope}${diffNote} for ${s.count} per student. That works, but students will mostly get the same questions. Aim for ${s.count * 2} or more.${actions}`;
        } else {
            out.classList.add("is-ok");
            out.innerHTML = `${s.available} questions ready${scope}${diffNote}: each student gets a different ${s.count}. Good variety.`;
        }
    };

    paperCards.forEach((card) => {
        $("[data-ew-subject]", card).addEventListener("change", () => { $("[data-ew-topics-value]", card).value = ""; renderTopics(card); updateBank(card); });
        $$("[data-ew-mode], [data-ew-diff]", card).forEach((r) => r.addEventListener("change", () => updateBank(card)));
        const count = $("[data-ew-count]", card);
        count.addEventListener("input", () => updateBank(card));
        const step = (d) => { count.value = Math.min(200, Math.max(1, (Number(count.value) || 0) + d)); updateBank(card); };
        $("[data-ew-dec]", card).addEventListener("click", () => step(-5));
        $("[data-ew-inc]", card).addEventListener("click", () => step(5));
        $("[data-ew-remove-paper]", card)?.addEventListener("click", () => {
            $("[data-ew-subject]", card).value = "";
            $("[data-ew-topics-value]", card).value = "";
            card.classList.add("hidden");
            updateAddPaper();
        });
        renderTopics(card);
        updateBank(card);
    });
    const updateAddPaper = () => { addPaperBtn?.classList.toggle("hidden", activePapers().length >= paperCards.length); };
    addPaperBtn?.addEventListener("click", () => {
        const next = paperCards.find((c) => c.classList.contains("hidden"));
        if (!next) return;
        next.classList.remove("hidden");
        $("[data-ew-subject]", next).focus();
        updateAddPaper();
    });
    updateAddPaper();

    /* ---------- Step 3: timing ---------- */
    const date = $("[data-ew-date]");
    const time = $("[data-ew-time]");
    const duration = $("[data-ew-duration]");
    const late = $("[data-ew-late]");
    const starts = $("[data-ew-starts]");
    const ends = $("[data-ew-ends]");
    const when = $("[data-ew-when]");
    const pad = (n) => String(n).padStart(2, "0");
    const localIso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
    const clock = (d) => d.toLocaleTimeString([], { hour: "numeric", minute: "2-digit" });
    const day = (d) => d.toLocaleDateString([], { weekday: "long", day: "numeric", month: "long" });
    const timing = () => {
        const start = new Date(`${date.value}T${time.value || "00:00"}`);
        const mins = Number(duration.value) || 0;
        const lateMins = Number(late.value) || 0;
        return { start, mins, lateMins, valid: !Number.isNaN(start.getTime()) && mins >= 5, end: new Date(start.getTime() + (mins + lateMins) * 60000) };
    };
    let whenText = "";
    const updateWhen = (fromFriendly = true) => {
        const t = timing();
        $$("[data-ew-minutes]").forEach((b) => b.classList.toggle("is-on", Number(b.dataset.ewMinutes) === t.mins));
        if (!t.valid) {
            when.className = "ew-summary is-bad";
            when.textContent = "Choose a date, a start time and at least 5 minutes.";
            whenText = "";
            return;
        }
        if (fromFriendly) { starts.value = localIso(t.start); ends.value = localIso(t.end); }
        const lastStart = new Date(t.start.getTime() + t.lateMins * 60000);
        const past = t.start.getTime() < Date.now();
        whenText = t.lateMins === 0
            ? `${day(t.start)} at ${clock(t.start)}. Everyone starts together and has ${t.mins} minutes; it closes at ${clock(t.end)}.`
            : `${day(t.start)}. Students can start between ${clock(t.start)} and ${clock(lastStart)} and each has ${t.mins} minutes. It closes at ${clock(t.end)}.`;
        when.className = "ew-summary" + (past ? " is-bad" : "");
        when.textContent = past ? `That time has already passed. ${whenText}` : whenText;
    };
    [date, time, duration, late].forEach((el) => el.addEventListener("input", () => updateWhen(true)));
    late.addEventListener("change", () => updateWhen(true));
    $$("[data-ew-minutes]").forEach((b) => b.addEventListener("click", () => { duration.value = b.dataset.ewMinutes; updateWhen(true); }));
    // Exact window typed by hand: reflect it in the friendly fields.
    [starts, ends].forEach((el) => el.addEventListener("change", () => {
        const s = new Date(starts.value);
        const e = new Date(ends.value);
        if (Number.isNaN(s.getTime()) || Number.isNaN(e.getTime())) return;
        date.value = starts.value.slice(0, 10);
        time.value = starts.value.slice(11, 16);
        const extra = Math.max(0, Math.round((e - s) / 60000) - (Number(duration.value) || 0));
        if (![...late.options].some((o) => Number(o.value) === extra)) late.add(new Option(`Up to ${extra} minutes late`, String(extra)));
        late.value = String(extra);
        updateWhen(false);
    }));

    /* ---------- Step 4: review + setting summaries ---------- */
    const checked = (name) => !!$(`[name="${name}"]`)?.checked;
    const val = (name) => $(`[name="${name}"]`)?.value ?? "";
    const sum = (key, text) => { const el = $(`[data-ew-sum="${key}"]`); if (el) el.textContent = text; };
    const updateSummaries = () => {
        sum("during", [checked("shuffle_questions") ? "shuffled" : "fixed order", checked("allow_back") ? "can go back" : "no going back", checked("calculator") ? "calculator" : ""].filter(Boolean).join(" · "));
        const release = $('[name="result_release"]:checked')?.value;
        sum("results", `${{ instant: "score right away", after_window: "score when it closes", manual: "you release scores" }[release] || ""} · pass ${val("pass_mark")}%`);
        const proctor = val("proctoring");
        sum("security", [val("access_code") ? "access code" : "", proctor && proctor !== "off" ? "camera on" : "camera off", checked("single_device") ? "one device" : ""].filter(Boolean).join(" · "));
        sum("paper", `${val("versions")} version(s)${Number(val("theory_max")) > 0 ? " · theory " + val("theory_max") + " marks" : ""}`);
        const extra = $("[data-ew-proctor-extra]");
        extra?.classList.toggle("hidden", proctor === "off");
    };
    form.addEventListener("change", updateSummaries);

    const problems = () => {
        const p = {};
        if (val("title").trim().length < 3) p[1] = "Give the exam a name (at least 3 letters).";
        else if (classBoxes.length && !classBoxes.some((b) => b.checked)) p[1] = "Choose at least one class.";
        const used = activePapers().map(paperState).filter((s) => s.subject);
        const names = used.map((s) => s.subject);
        if (!used.length) p[2] = "Choose a subject.";
        else if (new Set(names).size !== names.length) p[2] = "Each subject can only be added once.";
        else {
            const short = used.find((s) => s.available < s.count);
            if (short) p[2] = `${short.subject}: only ${short.available} question${short.available === 1 ? "" : "s"} ready for ${short.count}. Lower the number or add questions.`;
        }
        const t = timing();
        if (!t.valid) p[3] = "Choose a date, a start time and at least 5 minutes.";
        else if (t.start.getTime() < Date.now()) p[3] = "The start time has already passed. Pick a later time.";
        return p;
    };

    const updateReview = () => {
        const p = problems();
        const chosen = classBoxes.filter((b) => b.checked);
        const students = chosen.reduce((s, b) => s + Number(b.dataset.count || 0), 0);
        const classNames = chosen.map((b) => b.closest("label").querySelector(".font-semibold").textContent.trim());
        const papers = activePapers().map(paperState).filter((s) => s.subject).map((s) =>
            `${esc(s.subject)}: ${s.count} ${s.mode === "fixed" ? "hand-picked" : "random"} question${s.count === 1 ? "" : "s"}${s.chosenTopics.length ? " · " + esc(s.chosenTopics.join(", ")) : ""}${s.diff ? " · " + s.diff : ""}`);
        const rows = [
            ["Exam", esc(val("title").trim() || "—") + ` <span class="text-muted">· ${esc($('[name="type"]:checked')?.closest("label").textContent.trim() || "")}</span>`, 1],
            ["Classes", classNames.length ? `${esc(classNames.join(", "))} <span class="text-muted">· ${plural(students, "student")}</span>` : "—", 1],
            ["Written", isPaper() ? "On paper (print, then scan the shading sheets)" : "On a computer or phone (CBT)", 1],
            ["Questions", papers.length ? papers.join("<br>") : "—", 2],
            ["When", esc(whenText || "—"), 3],
        ];
        $("[data-ew-review]").innerHTML = rows.map(([label, html, step]) =>
            `<div><dt>${label}</dt><dd>${html}${p[step] && ["Exam", "Questions", "When"].includes(label) ? `<span class="is-problem block mt-1">${esc(p[step])}</span>` : ""}</dd><button type="button" data-ew-goto="${step}">Edit</button></div>`).join("");
        if (p[1] && !p[1].startsWith("Give")) {
            const classesRow = $("[data-ew-review] > div:nth-child(2) dd");
            classesRow.insertAdjacentHTML("beforeend", `<span class="is-problem block mt-1">${esc(p[1])}</span>`);
        }
        $$("[data-ew-review] [data-ew-goto]").forEach((b) => b.addEventListener("click", () => go(Number(b.dataset.ewGoto))));
        return p;
    };

    /* ---------- Navigation ---------- */
    const flash = (panel, message) => {
        let box = panel.querySelector(".ew-alert");
        if (!box) {
            box = document.createElement("p");
            box.className = "ew-alert field-error";
            box.setAttribute("role", "alert");
            (panel.classList.contains("card") ? panel : panel.firstElementChild).prepend(box);
        }
        box.textContent = message;
        box.hidden = !message;
    };
    const go = (n, scroll = true) => {
        current = Math.min(total, Math.max(1, n));
        panels.forEach((p) => p.classList.toggle("is-active", Number(p.dataset.ewStep) === current));
        const p = problems();
        stepButtons.forEach((b) => {
            const s = Number(b.dataset.ewGoto);
            if (s === current) b.setAttribute("aria-current", "step"); else b.removeAttribute("aria-current");
            b.classList.toggle("is-done", s < current && !p[s]);
        });
        nav.classList.toggle("is-first", current === 1);
        nav.classList.toggle("is-last", current === total);
        $("[data-ew-where]").textContent = `Step ${current} of ${total}`;
        if (current === total) { updateWhen(true); updateSummaries(); updateReview(); }
        if (scroll) document.querySelector("[data-ew-steps]")?.scrollIntoView({ behavior: "smooth", block: "start" });
    };
    stepButtons.forEach((b) => b.addEventListener("click", () => go(Number(b.dataset.ewGoto))));
    $("[data-ew-back]").addEventListener("click", () => go(current - 1));
    $("[data-ew-next]").addEventListener("click", () => {
        const p = problems();
        const panel = panels[current - 1];
        if (p[current]) { flash(panel, p[current]); return; }
        flash(panel, "");
        go(current + 1);
    });
    // Enter in a text box moves to the next step instead of submitting half a form.
    form.addEventListener("keydown", (e) => {
        if (e.key === "Enter" && e.target.matches("input:not([type=checkbox]):not([type=radio])") && current < total) {
            e.preventDefault();
            $("[data-ew-next]").click();
        }
    });
    form.addEventListener("submit", () => updateWhen(true));

    updateClasses();
    updateDelivery();
    updateWhen(true);
    updateSummaries();
    const start = Number(form.dataset.startStep) || 1;
    go(start, start > 1);
})();

/* "Which students?": "Everyone" and the department choices exclude each other. */
(() => {
    "use strict";
    const box = document.querySelector("[data-ew-depts]");
    if (!box) return;
    const all = box.querySelector("[data-ew-dept-all]");
    const depts = Array.from(box.querySelectorAll("[data-ew-dept]"));
    all.addEventListener("change", () => { if (all.checked) depts.forEach((d) => { d.checked = false; }); else if (!depts.some((d) => d.checked)) all.checked = true; });
    depts.forEach((d) => d.addEventListener("change", () => { all.checked = !depts.some((x) => x.checked); }));
})();
