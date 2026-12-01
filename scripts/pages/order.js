/* Order page: quick add, the options picker from a card, search, and the category bar that follows the scroll. */
(function () {
  "use strict";
  document.addEventListener("click", (e) => {
    const add = e.target.closest("[data-add]");
    if (add) { Cart.quickAdd(Number(add.dataset.add)); return; }
    const less = e.target.closest("[data-less]");
    if (less) { Cart.removeOne(Number(less.dataset.less)); return; }
    const card = e.target.closest(".pcard-order");
    if (card && (e.target.closest(".pcard-photo") || e.target.closest(".pcard-name"))) Cart.openPicker(Number(card.dataset.product));
  });

  // "Order again": put a past order's items back in the cart, as they are on today's menu
  const R = (window.PAGE || {}).reorder;
  if (R && R.lines) {
    const added = [];
    const skipped = [];
    const changed = [];
    R.lines.forEach((l) => {
      const p = Cart.menu[l.id];
      if (!p || p.avail === "UNAVAILABLE") { skipped.push(l.name); return; }
      let size = l.size;
      if (p.sizes.length && !p.sizes.some((s) => s.id === size)) {
        size = (p.sizes.find((s) => s.default) || p.sizes[0]).id;
        changed.push(l.name);
      } else if (!p.sizes.length) size = null;
      const offered = new Set(p.groups.flatMap((g) => g.options.map((o) => o.id)));
      const addons = l.addons.filter((a) => offered.has(a));
      if (addons.length < l.addons.length && !changed.includes(l.name)) changed.push(l.name);
      const before = Cart.qtyOf(p.id);
      if (Cart.add({ id: p.id, qty: l.qty, size, addons, note: l.note }, true)) {
        const got = Cart.qtyOf(p.id) - before;
        added.push(got + "× " + p.name);
        if (got < l.qty) changed.push(l.name + " (only " + got + " left)");
      } else skipped.push(l.name);
    });
    try { history.replaceState(null, "", location.pathname); } catch (e) { /* ignore */ }
    if (added.length) {
      let msg = "Added from " + R.number + ": " + added.join(", ") + ".";
      if (skipped.length) msg += " Not available today: " + skipped.join(", ") + ".";
      if (changed.length) msg += " Check the options of " + changed.join(", ") + ".";
      App.toast(msg);
      setTimeout(() => window.Wizard && Wizard.open(), 150);
    } else {
      App.toast("Nothing from " + R.number + " is available today" + (skipped.length ? " (" + skipped.join(", ") + ")" : "") + ".", "error");
    }
  } else if (R === null) {
    App.toast("That order was not found.", "error");
  }

  // open the product picker when arriving with #p123 (from the home page)
  const m = location.hash.match(/^#p(\d+)$/);
  if (m && Cart.menu[m[1]]) {
    const el = document.getElementById("p" + m[1]);
    if (el) el.scrollIntoView({ block: "center" });
    setTimeout(() => Cart.openPicker(Number(m[1])), 300);
  }

  // search
  const q = document.querySelector("[data-menu-search]");
  const empty = document.querySelector("[data-search-empty]");
  if (q) q.addEventListener("input", () => {
    const needle = q.value.trim().toLowerCase();
    let shown = 0;
    document.querySelectorAll("[data-menu-sec]").forEach((sec) => {
      let n = 0;
      sec.querySelectorAll(".pcard").forEach((c) => {
        const hit = !needle || c.dataset.name.includes(needle);
        c.hidden = !hit;
        if (hit) n++;
      });
      sec.hidden = n === 0 || (needle && sec.id === "featured");
      if (!sec.hidden) shown += n;
    });
    empty.hidden = shown > 0;
  });

  // highlight the category in view
  const links = Array.from(document.querySelectorAll("[data-catlink]"));
  const byId = {};
  links.forEach((l) => { byId[l.getAttribute("href").slice(1)] = l; });
  const spy = new IntersectionObserver((entries) => {
    entries.forEach((en) => {
      if (!en.isIntersecting) return;
      links.forEach((l) => l.classList.remove("is-current"));
      const l = byId[en.target.id];
      if (l) { l.classList.add("is-current"); l.scrollIntoView({ block: "nearest", inline: "center" }); }
    });
  }, { rootMargin: "-40% 0px -55% 0px" });
  document.querySelectorAll("[data-menu-sec]").forEach((s) => spy.observe(s));
})();
