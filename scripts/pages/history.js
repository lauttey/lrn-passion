/* ==========================================================================
   Order history: filters apply as soon as they change (the Show button is for keyboards
   and no-script), and "Pick dates" reveals the date fields. Cards open in scripts/order-popup.js.
   ========================================================================== */
(function () {
  "use strict";
  const form = document.querySelector("[data-history-filters]");
  if (!form) return;
  const range = form.querySelector("[data-range]");
  const dates = form.querySelector("[data-custom-dates]");
  const submit = () => { if (form.requestSubmit) form.requestSubmit(); else form.submit(); };
  form.addEventListener("submit", () => {
    // leave empty fields out of the address
    form.querySelectorAll("input, select").forEach((el) => { if (!el.value || (el.closest("[data-custom-dates]") && range.value !== "custom")) el.disabled = true; });
  });
  range.addEventListener("change", () => {
    dates.hidden = range.value !== "custom";
    if (range.value === "custom") { dates.querySelector("input").focus(); return; }
    submit();
  });
  form.querySelectorAll("select:not([data-range])").forEach((s) => s.addEventListener("change", submit));
  dates.querySelectorAll("input").forEach((i) => i.addEventListener("change", () => {
    const [a, b] = dates.querySelectorAll("input");
    if (a.value && b.value) submit();
  }));
  // search: wait for a pause in typing
  let t = null;
  const q = form.querySelector("input[name=q]");
  q.addEventListener("input", () => { clearTimeout(t); t = setTimeout(submit, 600); });
  if (q.value) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); }
  form.querySelector("[data-apply]").classList.add("visually-hidden");
})();
