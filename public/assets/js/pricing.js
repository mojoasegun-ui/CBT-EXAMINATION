/* Pricing page: Term / Year toggle (a year = 3 terms, no invented discounts) and the cost calculator. */
(() => {
    "use strict";
    const fmt = new Intl.NumberFormat("en-NG");
    let period = "term";
    const mult = () => (period === "year" ? 3 : 1);

    function prices() {
        document.querySelectorAll("[data-pr-amount]").forEach((b) => { b.textContent = "₦" + fmt.format(Number(b.dataset.term) * mult()); });
        document.querySelectorAll("[data-pr-unit]").forEach((s) => { s.textContent = period === "year" ? "per student / year" : "per student / term"; });
        calc();
    }

    const range = document.querySelector("[data-pr-students]");
    const count = document.querySelector("[data-pr-count]");
    function calc() {
        if (!range) return;
        const n = Number(range.value);
        count.textContent = fmt.format(n);
        document.querySelectorAll("[data-pr-total]").forEach((b) => {
            const max = Number(b.dataset.max);
            const over = max > 0 && n > max;
            b.textContent = over ? "Over the limit" : "₦" + fmt.format(Number(b.dataset.rate) * n * mult());
            b.classList.toggle("is-over", over);
        });
        document.querySelectorAll("[data-pr-total-unit]").forEach((s) => { s.textContent = period === "year" ? "per year" : "per term"; });
        range.style.setProperty("--pr-fill", ((n - Number(range.min)) / (Number(range.max) - Number(range.min)) * 100).toFixed(1) + "%");
    }

    document.querySelectorAll("[data-pr-period]").forEach((btn) => btn.addEventListener("click", () => {
        period = btn.dataset.prPeriod;
        document.querySelectorAll("[data-pr-period]").forEach((b) => b.setAttribute("aria-checked", String(b === btn)));
        prices();
    }));
    if (range) range.addEventListener("input", calc);
    prices();
})();
