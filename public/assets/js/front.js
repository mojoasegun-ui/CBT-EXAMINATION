/* Shared by every public page that uses the Aremu CBT header and footer.
   - A link to the page you are already on scrolls to the top instead of reloading it.
   - The menu link of the current page is marked as current.
   - Tapping a menu link closes the phone menu. */
(() => {
    "use strict";
    const strip = (p) => p.replace(/\/+$/, "") || "/";
    const here = strip(location.pathname);

    document.querySelectorAll(".hx-menu a[href], .hx-footer a[href]").forEach((a) => {
        try {
            const u = new URL(a.href, location.href);
            if (u.origin === location.origin && !u.hash && !u.search && strip(u.pathname) === here && a.closest(".hx-menu")) {
                a.setAttribute("aria-current", "page");
            }
        } catch (e) { /* ignore a link that is not a valid URL */ }
    });

    // The dock button for the page you are already on (e.g. "Register your school" on the register page) is not needed there.
    document.querySelectorAll(".hx-dock a[href]").forEach((a) => {
        try {
            const u = new URL(a.href, location.href);
            if (u.origin === location.origin && !u.hash && strip(u.pathname) === here) a.hidden = true;
        } catch (e) { /* ignore */ }
    });

    document.addEventListener("click", (e) => {
        const a = e.target.closest("a[href]");
        if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || a.target === "_blank") return;
        let u;
        try { u = new URL(a.href, location.href); } catch (err) { return; }
        if (u.origin !== location.origin) return;
        const sameDoc = strip(u.pathname) === here && u.search === location.search;
        if (!sameDoc || u.hash) return; // different page, or an in-page anchor the browser scrolls to by itself
        e.preventDefault();
        window.scrollTo({ top: 0, behavior: window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" });
        const menu = document.querySelector("[data-hx-menu]");
        const burger = document.querySelector("[data-hx-burger]");
        if (menu && menu.hasAttribute("data-open")) { menu.removeAttribute("data-open"); burger?.setAttribute("aria-expanded", "false"); }
    });
})();
