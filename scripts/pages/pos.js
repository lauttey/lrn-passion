/* ==========================================================================
   Staff POS: tap products to build the ticket (saved in this browser), filter by
   category or name, then Charge opens the ordering wizard in POS mode.
   ========================================================================== */
(function () {
  "use strict";
  if (!window.Cart) return;
  const grid = document.querySelector(".pos-grid");
  const ticket = document.getElementById("ticket");
  const lines = ticket.querySelector("[data-ticket-lines]");
  const items = ticket.querySelector("[data-ticket-items]");
  const subtotal = ticket.querySelector("[data-ticket-subtotal]");
  const charge = ticket.querySelector("[data-ticket-charge]");
  const clearBtn = ticket.querySelector("[data-ticket-clear]");
  const toggle = ticket.querySelector("[data-ticket-toggle]");
  const search = document.querySelector("[data-pos-search]");
  const empty = document.querySelector("[data-pos-empty]");
  let cat = "";

  // ---------- adding ----------
  const bump = (id) => {
    const card = grid.querySelector(".pcard-pos[data-product='" + id + "']");
    if (card) { card.classList.remove("is-bumped"); void card.offsetWidth; card.classList.add("is-bumped"); }
    const n = ticket.querySelector(".ticket-n");
    if (n) { n.classList.remove("cart-bump"); void n.offsetWidth; n.classList.add("cart-bump"); }
  };
  grid.addEventListener("click", (e) => {
    const card = e.target.closest(".pcard-pos");
    if (!card || card.disabled) return;
    const id = Number(card.dataset.product);
    const p = Cart.menu[id];
    if (!p) return;
    // sizes and required choices open the picker; optional add-ons can be changed from the ticket line
    if (p.sizes.length || p.groups.some((g) => g.required)) { Cart.openPicker(id); return; }
    if (Cart.add({ id, qty: 1 })) bump(id);
  });
  let prevCount = Cart.count();
  Cart.onChange(() => {
    const grew = Cart.count() > prevCount;
    prevCount = Cart.count();
    paint();
    const last = Cart.lines[Cart.lines.length - 1];
    if (grew && last) {
      const row = lines.querySelector("[data-key='" + CSS.escape(last.key) + "']");
      if (row) { row.classList.add("is-new"); setTimeout(() => row.classList.remove("is-new"), 700); }
    }
  });

  // ---------- ticket ----------
  function paint() {
    Cart.renderLines(lines, { thumbs: false, emptyTitle: "No items yet", emptyText: "Tap a product to add it to the ticket." });
    const n = Cart.count();
    const problems = Cart.problems();
    items.textContent = n ? n + (n === 1 ? " item" : " items") : "No items yet";
    subtotal.textContent = App.money(Cart.subtotal());
    charge.disabled = !n || problems.length > 0;
    charge.textContent = n ? "Charge " + App.money(Cart.subtotal()) : "Charge";
    clearBtn.hidden = !n;
    if (toggle) toggle.setAttribute("aria-label", ticket.classList.contains("is-expanded") ? "Hide the ticket" : "Show the ticket (" + n + ")");
  }
  clearBtn.addEventListener("click", async () => {
    if (await App.confirm({ title: "Clear the ticket?", text: "This removes all " + Cart.count() + " items.", confirm: "Clear ticket", danger: true })) Cart.clear();
  });
  if (toggle) {
    const flip = () => {
      const open = ticket.classList.toggle("is-expanded");
      toggle.setAttribute("aria-expanded", open ? "true" : "false");
      paint();
    };
    toggle.addEventListener("click", flip);
    ticket.querySelector(".ticket-head h2").addEventListener("click", () => { if (getComputedStyle(toggle).display !== "none") flip(); });
  }

  // ---------- filters ----------
  function filter() {
    const q = (search.value || "").trim().toLowerCase();
    let shown = 0;
    grid.querySelectorAll(".pcard-pos").forEach((c) => {
      const ok = (!cat || c.dataset.cat === cat) && (!q || c.dataset.name.includes(q));
      c.hidden = !ok;
      if (ok) shown++;
    });
    empty.hidden = shown > 0;
  }
  document.querySelectorAll("[data-pos-cat]").forEach((b) => b.addEventListener("click", () => {
    cat = b.dataset.posCat;
    document.querySelectorAll("[data-pos-cat]").forEach((x) => x.setAttribute("aria-pressed", x === b ? "true" : "false"));
    filter();
  }));
  search.addEventListener("input", filter);
  document.addEventListener("keydown", (e) => {
    if (e.key === "/" && !e.target.closest("input, textarea, select, dialog")) { e.preventDefault(); search.focus(); }
  });

  document.body.classList.add("has-dock");
  paint();
})();
