"use strict";
/* Aremu Systems public home: sticky header, dropdowns, mobile menu, reveal on scroll. No dependencies. */
(() => {
    const root = document.documentElement;
    root.classList.add("am-js");

    const header = document.querySelector("[data-am-header]");
    const onScroll = () => header && header.classList.toggle("is-solid", window.scrollY > 24);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });

    const dds = [...document.querySelectorAll("[data-am-dd]")];
    const closeAll = (except) => dds.forEach((d) => {
        if (d === except) return;
        d.classList.remove("is-open");
        d.querySelector("[data-am-dd-btn]")?.setAttribute("aria-expanded", "false");
    });
    dds.forEach((d) => {
        const btn = d.querySelector("[data-am-dd-btn]");
        btn?.addEventListener("click", (e) => {
            e.stopPropagation();
            const open = !d.classList.contains("is-open");
            closeAll(d);
            d.classList.toggle("is-open", open);
            btn.setAttribute("aria-expanded", String(open));
        });
    });
    document.addEventListener("click", () => closeAll(null));
    document.addEventListener("keydown", (e) => { if (e.key === "Escape") closeAll(null); });

    const burger = document.querySelector("[data-am-burger]");
    const menu = document.querySelector("[data-am-menu]");
    const setMenu = (open) => {
        if (!menu || !burger) return;
        menu.classList.toggle("hidden", !open);
        burger.setAttribute("aria-expanded", String(open));
        header?.classList.toggle("is-solid", open || window.scrollY > 24);
    };
    burger?.addEventListener("click", () => setMenu(menu.classList.contains("hidden")));
    document.querySelectorAll("[data-am-close]").forEach((a) => a.addEventListener("click", () => setMenu(false)));

    const items = [...document.querySelectorAll(".am-reveal")];
    if (!("IntersectionObserver" in window)) { items.forEach((el) => el.classList.add("is-in")); return; }
    const io = new IntersectionObserver((entries) => entries.forEach((en) => {
        if (en.isIntersecting) { en.target.classList.add("is-in"); io.unobserve(en.target); }
    }), { threshold: 0.12, rootMargin: "0px 0px -40px 0px" });
    items.forEach((el) => io.observe(el));
})();
