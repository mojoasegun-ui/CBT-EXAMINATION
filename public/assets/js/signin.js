/* Sign-in pages (layouts/signin.php): instant Student / Teacher / Admin tab switching (the tabs stay real links without
   JavaScript), real platform figures counting up when they come into view, and a gentle parallax on the 3D students.
   Password show/hide and the button loading state come from portal.js. */
(() => {
    "use strict";
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    // ---- Role tabs -------------------------------------------------------------------------------------------------
    const tabs = Array.from(document.querySelectorAll("[data-si-tab]"));
    const heading = document.querySelector("[data-si-h]");
    const sub = document.querySelector("[data-si-sub]");
    tabs.forEach((tab) => {
        tab.addEventListener("click", (event) => {
            const panel = tab.dataset.siTarget ? document.querySelector(`[data-si-panel="${tab.dataset.siTarget}"]`) : null;
            if (!panel || event.metaKey || event.ctrlKey || event.shiftKey) return; // Parent, or a new tab: follow the link
            event.preventDefault();
            document.querySelectorAll("[data-si-panel]").forEach((p) => { p.hidden = p !== panel; });
            tabs.forEach((t) => (t === tab ? t.setAttribute("aria-current", "page") : t.removeAttribute("aria-current")));
            if (heading) heading.textContent = tab.dataset.h || heading.textContent;
            if (sub) sub.textContent = tab.dataset.sub || sub.textContent;
            panel.classList.remove("si-panel-in");
            void panel.offsetWidth; // restart the entrance animation
            panel.classList.add("si-panel-in");
            try { history.replaceState(null, "", tab.href); } catch (e) { /* ignore */ }
            const first = panel.querySelector("input:not([type=hidden]):not([value]), input:not([type=hidden])[value='']");
            if (first && window.matchMedia("(min-width: 900px)").matches) first.focus({ preventScroll: true });
        });
    });

    // ---- Figures count up (they are already correct in the HTML; this only animates them) -----------------------
    const counters = Array.from(document.querySelectorAll("[data-count-to]"));
    if (!reduce && counters.length && "IntersectionObserver" in window) {
        const fmt = new Intl.NumberFormat("en-NG");
        const run = (el) => {
            const end = Number(el.dataset.countTo) || 0;
            const start = performance.now();
            const tick = (now) => {
                const t = Math.min(1, (now - start) / 1400);
                el.textContent = fmt.format(Math.round(end * (1 - Math.pow(1 - t, 3))));
                if (t < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        };
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => { if (entry.isIntersecting) { run(entry.target); io.unobserve(entry.target); } });
        }, { threshold: 0.6 });
        counters.forEach((el) => io.observe(el));
    }

    // ---- Parallax: the students lean a little towards the pointer (desktop only) ----------------------------------
    const figure = document.querySelector("[data-sx-parallax]");
    if (figure && !reduce && window.matchMedia("(pointer: fine) and (min-width: 1200px)").matches) {
        let frame = 0;
        window.addEventListener("pointermove", (event) => {
            if (frame) return;
            frame = requestAnimationFrame(() => {
                frame = 0;
                const x = event.clientX / window.innerWidth - 0.5;
                const y = event.clientY / window.innerHeight - 0.5;
                figure.style.setProperty("--px", (x * 14).toFixed(1) + "px");
                figure.style.setProperty("--py", (y * 10).toFixed(1) + "px");
                figure.style.setProperty("--ry", (x * 5).toFixed(2) + "deg");
            });
        }, { passive: true });
    }
})();

/* Front-door menu on phones and tablets: open/close, Escape and link taps close it, label kept in sync for screen readers. */
(() => {
    "use strict";
    const burger = document.querySelector("[data-hx-burger]");
    const menu = document.querySelector("[data-hx-menu]");
    if (!burger || !menu) return;
    const set = (open) => {
        burger.setAttribute("aria-expanded", String(open));
        burger.setAttribute("aria-label", open ? "Close menu" : "Open menu");
        if (open) menu.setAttribute("data-open", ""); else menu.removeAttribute("data-open");
    };
    burger.addEventListener("click", () => set(burger.getAttribute("aria-expanded") !== "true"));
    menu.addEventListener("click", (e) => { if (e.target.closest("a")) set(false); });
    document.addEventListener("keydown", (e) => { if (e.key === "Escape" && burger.getAttribute("aria-expanded") === "true") { set(false); burger.focus(); } });
    window.addEventListener("resize", () => { if (window.innerWidth > 1099) set(false); }, { passive: true });
})();
