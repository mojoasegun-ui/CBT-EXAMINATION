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

/* Phones: hero slider (swipe, dots, gentle autoplay that stops when touched) and the sign-in card as a slide-up sheet. */
(() => {
    "use strict";
    const phone = window.matchMedia("(max-width: 767px)");
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    // ---- Slider ---------------------------------------------------------------------------------------------------
    const track = document.querySelector("[data-hx-track]");
    const dots = document.querySelector("[data-hx-dots]");
    if (track && dots) {
        const slides = Array.from(track.querySelectorAll(".hx-slide-m")); // the phone banner slides (the desktop picture is hidden there)
        const buttons = Array.from(dots.children);
        let index = 0;
        let timer = 0;
        const go = (i, smooth = true) => {
            index = (i + slides.length) % slides.length;
            track.scrollTo({ left: slides[index].offsetLeft - track.offsetLeft, behavior: smooth && !reduce ? "smooth" : "auto" });
        };
        const mark = () => buttons.forEach((b, i) => (i === index ? b.setAttribute("aria-current", "true") : b.removeAttribute("aria-current")));
        const stop = () => { clearInterval(timer); timer = 0; };
        const start = () => { if (!reduce && phone.matches && !timer) timer = setInterval(() => go(index + 1), 4500); };
        buttons.forEach((b, i) => b.addEventListener("click", () => { stop(); go(i); }));
        let frame = 0;
        track.addEventListener("scroll", () => {
            if (frame) return;
            frame = requestAnimationFrame(() => {
                frame = 0;
                const i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
                if (i !== index) { index = Math.max(0, Math.min(slides.length - 1, i)); mark(); }
            });
        }, { passive: true });
        ["pointerdown", "touchstart", "focusin"].forEach((t) => track.addEventListener(t, stop, { passive: true }));
        const setup = () => { dots.hidden = !phone.matches; if (phone.matches) start(); else { stop(); track.scrollLeft = 0; } };
        phone.addEventListener("change", setup);
        document.addEventListener("visibilitychange", () => (document.hidden ? stop() : start()));
        setup();
    }

    // ---- Sign-in sheet ------------------------------------------------------------------------------------------------
    const login = document.querySelector("[data-hx-login]");
    const backdrop = document.querySelector("[data-hx-backdrop]");
    const bar = document.querySelector("[data-hx-mbar]");
    if (!login || !backdrop) return;
    let lastFocus = null;
    const isOpen = () => login.classList.contains("is-open");
    const open = () => {
        if (!phone.matches) { login.scrollIntoView({ behavior: reduce ? "auto" : "smooth", block: "center" }); return; }
        lastFocus = document.activeElement;
        backdrop.hidden = false;
        requestAnimationFrame(() => { login.classList.add("is-open"); backdrop.classList.add("is-open"); });
        document.documentElement.classList.add("hx-locked");
        const panel = login.querySelector("[data-si-panel]:not([hidden])") || login;
        const field = panel.querySelector("input:not([type=hidden]):not([type=checkbox])");
        setTimeout(() => field?.focus({ preventScroll: true }), 320);
    };
    const close = () => {
        login.classList.remove("is-open");
        backdrop.classList.remove("is-open");
        document.documentElement.classList.remove("hx-locked");
        setTimeout(() => { if (!isOpen()) backdrop.hidden = true; }, 320);
        if (lastFocus && typeof lastFocus.focus === "function") lastFocus.focus({ preventScroll: true });
    };
    // The hero isolates its layers, which would keep the sheet under the backdrop: on phones the card lives at the top
    // level of the page, and goes back to its place in the hero on bigger screens.
    const home = document.createComment("sign-in card");
    login.parentNode.insertBefore(home, login);
    const mode = () => {
        const sheet = phone.matches;
        if (sheet && login.parentNode !== document.body) document.body.appendChild(login);
        if (!sheet && login.parentNode === document.body) home.parentNode.insertBefore(login, home.nextSibling);
        document.body.classList.toggle("hx-sheet-mode", sheet);
        if (sheet) { login.setAttribute("role", "dialog"); login.setAttribute("aria-modal", "true"); login.setAttribute("aria-label", "Sign in"); }
        else { login.removeAttribute("role"); login.removeAttribute("aria-modal"); login.removeAttribute("aria-label"); if (isOpen()) close(); }
    };
    document.addEventListener("click", (e) => {
        if (e.target.closest("[data-hx-open-login]")) { e.preventDefault(); open(); }
        else if (e.target.closest("[data-hx-close-login]") || e.target === backdrop) close();
    });
    document.addEventListener("keydown", (e) => { if (e.key === "Escape" && isOpen()) close(); });
    phone.addEventListener("change", mode);
    mode();
    // The quick bar appears once the main "Log In" button has scrolled away.
    if (bar) {
        const cta = document.querySelector(".hx-mobile-cta");
        const toggle = () => bar.classList.toggle("is-shown", phone.matches && !!cta && cta.getBoundingClientRect().bottom < 0 && !isOpen());
        window.addEventListener("scroll", toggle, { passive: true });
        toggle();
    }
    // Back after a failed sign-in, or opened with #login: show the sheet straight away.
    if (phone.matches && (document.body.dataset.hxOpen === "1" || location.hash === "#login")) open();
})();

/* Front page cards slide up a little as they scroll into view (they are always visible; this only adds motion). */
(() => {
    const cards = document.querySelectorAll("[data-hx-reveal]");
    if (!cards.length || !("IntersectionObserver" in window)) return;
    const io = new IntersectionObserver((entries) => entries.forEach((en) => {
        if (!en.isIntersecting) return;
        const i = Array.prototype.indexOf.call(en.target.parentElement.children, en.target);
        en.target.style.animationDelay = (i % 3) * 90 + "ms";
        en.target.classList.add("is-in");
        io.unobserve(en.target);
    }), { rootMargin: "0px 0px -8% 0px" });
    cards.forEach((c) => io.observe(c));
})();
