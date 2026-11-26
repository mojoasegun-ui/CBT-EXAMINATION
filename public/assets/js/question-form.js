/* Question form helpers: "Paste a whole question" and "Add option E". The server still validates everything. */
(() => {
    "use strict";
    const form = document.querySelector("form[data-question-form]");
    if (!form) return;
    const field = (name) => form.querySelector(`[name="${name}"]`);
    const set = (name, value) => {
        const el = field(name);
        if (!el) return;
        el.value = value;
        el.dispatchEvent(new Event("input", { bubbles: true }));
    };
    const showE = () => {
        form.querySelector("[data-option-e]")?.classList.remove("hidden");
        form.querySelector("[data-add-e]")?.remove();
    };

    form.querySelector("[data-add-e]")?.addEventListener("click", () => {
        showE();
        field("option_e")?.focus();
    });

    /**
     * Understands the usual ways questions are written:
     *   "1. Question text"  then  "A. ..." / "(b) ..." / "C) ..." / "d: ..."  then  "Answer: B" / "Ans - (c)" / "Key: D"
     *   and optionally "Explanation: ..." / "Solution: ...". Options may also sit on one line: "A. 2  B. 4  C. 6  D. 8".
     */
    const parse = (raw) => {
        const lines = raw.replace(/\r/g, "").split("\n").map((l) => l.trim());
        const out = { body: [], options: {}, answer: "", explanation: [] };
        let mode = "body";
        let last = "";
        const optionRe = /^\(?([A-Ea-e])[\).:\-]\s+(.+)$/;
        const answerRe = /^(?:ans(?:wer)?|correct(?:\s+answer)?|key)\s*[:\-.=]?\s*\(?([A-Ea-e])\)?\b/i;
        const explainRe = /^(?:explanation|reason|solution|working)\s*[:\-.]\s*(.*)$/i;
        for (const line of lines) {
            if (line === "") continue;
            let m;
            if ((m = line.match(answerRe))) { out.answer = m[1].toUpperCase(); mode = "after"; continue; }
            if ((m = line.match(explainRe))) { mode = "explain"; if (m[1]) out.explanation.push(m[1]); continue; }
            if (mode === "explain") { out.explanation.push(line); continue; }
            // Several options on one line: "A. 2   B. 4   C. 6   D. 8"
            const inline = [...line.matchAll(/(?:^|\s{2,}|\t)\(?([A-Ea-e])[\).:]\s+(.+?)(?=(?:\s{2,}|\t)\(?[A-Ea-e][\).:]\s|$)/g)];
            if (inline.length >= 2) {
                inline.forEach((x) => { out.options[x[1].toUpperCase()] = x[2].trim(); });
                mode = "options"; last = "";
                continue;
            }
            if ((m = line.match(optionRe)) && (mode !== "body" || out.body.length > 0)) {
                last = m[1].toUpperCase();
                out.options[last] = m[2].trim();
                mode = "options";
                continue;
            }
            if (mode === "body") { out.body.push(line); continue; }
            if (mode === "options" && last) { out.options[last] += " " + line; }
        }
        if (out.body.length) out.body[0] = out.body[0].replace(/^(?:q(?:uestion)?\s*)?\d{1,3}\s*[.):-]\s*/i, "");
        return out;
    };

    const box = document.querySelector("[data-paste-box]");
    const status = box?.querySelector("[data-paste-status]");
    box?.querySelector("[data-paste-fill]")?.addEventListener("click", () => {
        const input = box.querySelector("[data-paste-input]");
        const q = parse(input.value);
        const letters = Object.keys(q.options);
        if (!q.body.length || letters.length < 2) {
            status.className = "text-sm text-red-600";
            status.textContent = "Could not find the question and at least two options. Put each option on its own line, starting with A. B. C. D.";
            return;
        }
        set("body", q.body.join("\n"));
        ["A", "B", "C", "D", "E"].forEach((L) => set("option_" + L.toLowerCase(), q.options[L] || ""));
        if (q.options.E) showE();
        if (q.explanation.length) set("explanation", q.explanation.join(" "));
        const radio = q.answer ? form.querySelector(`input[name="correct_option"][value="${q.answer}"]`) : null;
        if (radio) radio.checked = true;
        status.className = "text-sm " + (radio ? "text-emerald-700" : "text-amber-700");
        status.textContent = radio
            ? `Filled: question, ${letters.length} options, answer ${q.answer}. Check it, choose the subject, then save.`
            : `Filled the question and ${letters.length} options. No answer line found: tap the letter of the correct option.`;
        box.open = false;
        input.value = "";
        field("body")?.scrollIntoView({ behavior: "smooth", block: "center" });
    });
})();
