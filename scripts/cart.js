/* ==========================================================================
   Cart: lines saved in this browser, priced from the live menu (window.PAGE.menu),
   quick add, and the options picker for sizes and add-ons.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const menu = {};
  (P.menu || []).forEach((p) => { menu[p.id] = p; });
  const storeKey = (P.cartKey || "passion.cart.") + (window.APP.user || "guest");
  const word = P.cartWord || "cart";            // "cart" for customers, "ticket" at the POS
  const inWord = word === "cart" ? " in cart" : " on the " + word;
  const listeners = [];

  const Cart = { menu, lines: [] };
  window.Cart = Cart;

  Cart.load = () => {
    try { Cart.lines = JSON.parse(localStorage.getItem(storeKey) || "[]").filter((l) => menu[l.id]); } catch (e) { Cart.lines = []; }
  };
  Cart.save = () => {
    try { localStorage.setItem(storeKey, JSON.stringify(Cart.lines)); } catch (e) { /* storage off */ }
    listeners.forEach((fn) => fn());
    window.dispatchEvent(new Event("cart:change"));
  };
  Cart.onChange = (fn) => listeners.push(fn);

  const keyOf = (l) => [l.id, l.size || 0, (l.addons || []).slice().sort((a, b) => a - b).join("."), l.note || ""].join("|");

  Cart.unitPrice = (l) => {
    const p = menu[l.id];
    if (!p) return 0;
    let u = p.price;
    if (l.size) { const s = p.sizes.find((x) => x.id === l.size); if (s) u += s.add; }
    (l.addons || []).forEach((aid) => p.groups.forEach((g) => g.options.forEach((o) => { if (o.id === aid) u += o.price; })));
    return Math.round(u * 100) / 100;
  };
  Cart.optionsText = (l) => {
    const p = menu[l.id];
    const parts = [];
    if (l.size) { const s = p.sizes.find((x) => x.id === l.size); if (s) parts.push(s.name); }
    (l.addons || []).forEach((aid) => p.groups.forEach((g) => g.options.forEach((o) => { if (o.id === aid) parts.push(o.name); })));
    if (l.note) parts.push("“" + l.note + "”");
    return parts.join(" · ");
  };
  Cart.count = () => Cart.lines.reduce((n, l) => n + l.qty, 0);
  Cart.qtyOf = (id) => Cart.lines.filter((l) => l.id === id).reduce((n, l) => n + l.qty, 0);
  Cart.subtotal = () => Math.round(Cart.lines.reduce((s, l) => s + Cart.unitPrice(l) * l.qty, 0) * 100) / 100;
  /** Problems that block checkout: unavailable items or more than the stock left. */
  Cart.problems = () => {
    const out = [];
    const seen = {};
    Cart.lines.forEach((l) => {
      const p = menu[l.id];
      if (p.avail === "UNAVAILABLE") out.push({ key: l.key, text: p.name + " is unavailable now. Remove it to continue." });
      seen[l.id] = (seen[l.id] || 0) + l.qty;
    });
    Object.keys(seen).forEach((id) => {
      const p = menu[id];
      if (p.avail !== "UNAVAILABLE" && p.max !== null && seen[id] > p.max) out.push({ id: Number(id), text: "Only " + p.max + " " + p.name + " left. Lower the quantity." });
    });
    return out;
  };

  Cart.add = (line, silent) => {
    const p = menu[line.id];
    if (!p || p.avail === "UNAVAILABLE") { App.toast((p ? p.name : "That item") + " is unavailable right now.", "error"); return false; }
    const room = p.max === null ? 99 : p.max - Cart.qtyOf(p.id);
    if (room <= 0) { App.toast("That's all the " + p.name + " we have left today.", "error"); return false; }
    const qty = Math.min(line.qty || 1, room);
    const l = { id: p.id, qty, size: line.size || null, addons: line.addons || [], note: (line.note || "").trim() };
    l.key = keyOf(l);
    const same = Cart.lines.find((x) => x.key === l.key);
    if (same) same.qty += qty; else Cart.lines.push(l);
    Cart.save();
    if (!silent) {
      const slow = p.avail === "TAKES_LONGER" ? "Baked to order, about " + (p.bake || 20) + " min more" : "";
      if (P.cartQuiet) { if (slow) App.toast("Added " + qty + " × " + p.name + ". " + slow + "."); }
      else if (!Cart.bubble(p, qty, slow)) App.toast("Added " + qty + " × " + p.name + (slow ? ". " + slow : "") + ".");
      document.querySelectorAll("[data-cart-open]").forEach((b) => { b.classList.remove("cart-bump"); void b.offsetWidth; b.classList.add("cart-bump"); });
    }
    return true;
  };
  /**
   * The "[photo] 2×" speech bubble beside the Cart item in the side panel (or above the phone cart bar) when
   * something is added. Returns false when neither is on screen, so the caller falls back to a toast.
   */
  let bubbleEl = null, bubbleTimer = 0;
  const onScreen = (el) => {
    if (!el || el.hidden) return null;
    const r = el.getBoundingClientRect();
    return r.width > 0 && r.height > 0 && r.left >= 0 && r.right <= window.innerWidth && r.top >= 0 && r.bottom <= window.innerHeight ? r : null;
  };
  Cart.bubble = (p, qty, slow) => {
    const nav = document.querySelector(".sidenav .navlink-cart");
    const bar = document.querySelector("[data-cartbar]");
    let r = onScreen(nav), side = "right";
    if (!r) { r = onScreen(bar); side = "top"; }
    if (!r) return false;
    if (!bubbleEl) {
      bubbleEl = document.createElement("div");
      bubbleEl.className = "cart-bubble";
      bubbleEl.setAttribute("role", "status");
      bubbleEl.setAttribute("aria-live", "polite");
      document.body.appendChild(bubbleEl);
    }
    bubbleEl.innerHTML = "<span class='cart-bubble-img'><img src='" + App.esc(p.image) + "' alt=''></span>" +
      "<span class='cart-bubble-text'><strong>" + qty + "×</strong>" + (slow ? "<small>" + App.esc(slow) + "</small>" : "") + "</span>" +
      "<span class='visually-hidden'>" + App.esc("Added " + qty + " " + p.name + " to the cart") + "</span>";
    bubbleEl.title = qty + " × " + p.name;
    bubbleEl.className = "cart-bubble is-" + side;
    bubbleEl.style.left = bubbleEl.style.top = bubbleEl.style.bottom = bubbleEl.style.right = "";
    const h = bubbleEl.offsetHeight, w = bubbleEl.offsetWidth;
    if (side === "right") {
      bubbleEl.style.left = Math.round(r.right + 12) + "px";
      bubbleEl.style.top = Math.round(r.top + r.height / 2 - h / 2) + "px";
    } else {
      bubbleEl.style.left = Math.round(Math.min(window.innerWidth - w - 12, Math.max(12, r.right - w - 8))) + "px";
      bubbleEl.style.top = Math.round(r.top - h - 12) + "px";
    }
    bubbleEl.classList.remove("is-on"); void bubbleEl.offsetWidth; bubbleEl.classList.add("is-on");
    clearTimeout(bubbleTimer);
    bubbleTimer = setTimeout(() => bubbleEl.classList.remove("is-on"), slow ? 3800 : 2200);
    return true;
  };
  Cart.setQty = (key, qty) => {
    const l = Cart.lines.find((x) => x.key === key);
    if (!l) return;
    const p = menu[l.id];
    if (qty <= 0) { Cart.lines = Cart.lines.filter((x) => x.key !== key); Cart.save(); return; }
    const others = Cart.qtyOf(l.id) - l.qty;
    if (p.max !== null && qty + others > p.max) { App.toast("Only " + p.max + " " + p.name + " left today.", "error"); qty = Math.max(1, p.max - others); }
    l.qty = Math.min(qty, 50);
    Cart.save();
  };
  Cart.clear = () => { Cart.lines = []; Cart.save(); };
  /** One less of a product: takes it off the line added last (so a size or add-on choice made last goes first). */
  Cart.removeOne = (id) => {
    const p = menu[id];
    for (let i = Cart.lines.length - 1; i >= 0; i--) {
      const l = Cart.lines[i];
      if (l.id !== id) continue;
      l.qty -= 1;
      if (l.qty <= 0) Cart.lines.splice(i, 1);
      Cart.save();
      if (!P.cartQuiet && p) App.toast("Removed 1 × " + p.name + ".");
      return true;
    }
    return false;
  };

  /** Add straight away, or open the picker when the product needs a size or a required choice. */
  Cart.quickAdd = (id) => {
    const p = menu[id];
    if (!p) return;
    const needs = p.sizes.length || p.groups.some((g) => g.required);
    if (needs) Cart.openPicker(id); else Cart.add({ id, qty: 1 });
  };

  /** The options picker. With editKey it changes a line that is already in the cart. */
  Cart.openPicker = (id, editKey) => {
    const p = menu[id];
    if (!p) return;
    const editing = editKey ? Cart.lines.find((x) => x.key === editKey) : null;
    const def = editing && editing.size ? (p.sizes.find((s) => s.id === editing.size) || p.sizes[0]) : (p.sizes.find((s) => s.default) || p.sizes[0]);
    const had = editing ? editing.addons || [] : null;
    let qty = editing ? editing.qty : 1;
    const availLine = p.avail === "TAKES_LONGER"
      ? "<p class='avail avail-slow'>" + App.icon("snow") + "Baked to order from frozen, about " + (p.bake || 20) + " min more</p>"
      : (p.avail === "UNAVAILABLE" ? "<p class='avail avail-out'>Unavailable right now</p>" : (p.note && /^Only/.test(p.note) ? "<p class='avail avail-low'>" + App.esc(p.note) + "</p>" : ""));
    let body = "<div class='opt-head'><span class='cart-thumb'><img src='" + App.esc(p.image) + "' alt=''></span><div><p class='muted small'>" + App.esc(p.cat) + "</p>" +
      "<p>" + App.esc(p.desc || "") + "</p>" + availLine + "</div></div>";
    if (p.sizes.length) {
      body += "<div class='opt-group'><h4>Size</h4><div class='opt-list'>" + p.sizes.map((s) =>
        "<label class='opt'><input type='radio' name='size' value='" + s.id + "'" + (s.id === def.id ? " checked" : "") + "><span>" + App.esc(s.name) + (s.add ? " <em>+" + App.moneyShort(s.add) + "</em>" : "") + "</span></label>").join("") + "</div></div>";
    }
    p.groups.forEach((g) => {
      const single = g.type === "SINGLE";
      body += "<div class='opt-group'><h4>" + App.esc(g.name) + " <small>" + (g.required ? "Choose one" : (single ? "Optional" : "Optional, up to " + (g.max || g.options.length))) + "</small></h4><div class='opt-list'>" +
        g.options.map((o, i) => "<label class='opt'><input type='" + (single ? "radio" : "checkbox") + "' name='g" + g.id + "' value='" + o.id + "'" + ((had ? had.includes(o.id) : single && g.required && i === 0) ? " checked" : "") +
          " data-group='" + g.id + "'" + (g.max ? " data-max='" + g.max + "'" : "") + "><span>" + App.esc(o.name) + (o.price ? " <em>+" + App.moneyShort(o.price) + "</em>" : "") + "</span></label>").join("") + "</div></div>";
    });
    body += "<div class='field' style='margin-top:16px'><label for='pick-note'>Special request <span class='faint'>(optional)</span></label><input class='input' id='pick-note' maxlength='120' placeholder='e.g. less ice, cut in half' value='" + App.esc(editing ? editing.note : "") + "'></div>";
    const dlg = App.dialog({
      title: p.name, body, autofocus: false,
      actions: ["<div class='qty' style='margin-right:auto'><button type='button' class='qty-less' data-q='-1' aria-label='One less'>" + App.icon("minus") + "</button><span data-qv>" + qty + "</span><button type='button' class='qty-more' data-q='1' aria-label='One more'>" + App.icon("plus") + "</button></div>",
        "<button type='submit' class='btn btn-go' data-pick-add" + (p.avail === "UNAVAILABLE" ? " disabled" : "") + ">Add to " + word + "</button>"],
    });
    const f = dlg.form;
    const read = () => {
      const size = f.querySelector("input[name=size]:checked");
      const addons = Array.from(f.querySelectorAll("input[data-group]:checked")).map((i) => Number(i.value));
      return { id, qty, size: size ? Number(size.value) : null, addons, note: f.querySelector("#pick-note").value };
    };
    const refresh = () => {
      f.querySelector("[data-qv]").textContent = qty;
      f.querySelector("[data-pick-add]").textContent = (editing ? "Update" : "Add to " + word) + " · " + App.money(Cart.unitPrice(read()) * qty);
    };
    f.querySelectorAll("input[type=checkbox][data-max]").forEach((c) => c.addEventListener("change", () => {
      const grp = f.querySelectorAll("input[data-group='" + c.dataset.group + "']:checked");
      if (grp.length > Number(c.dataset.max)) { c.checked = false; App.toast("Up to " + c.dataset.max + " for this group.", "error"); }
      refresh();
    }));
    f.querySelectorAll("input").forEach((i) => i.addEventListener("change", refresh));
    f.querySelectorAll("[data-q]").forEach((b) => b.addEventListener("click", () => {
      const max = p.max === null ? 50 : Math.max(1, p.max - Cart.qtyOf(id) + (editing ? editing.qty : 0));
      qty = Math.max(1, Math.min(max, qty + Number(b.dataset.q)));
      refresh();
    }));
    f.onsubmit = (e) => {
      e.preventDefault();
      if (!editing) { if (Cart.add(read())) dlg.close(); return; }
      const before = Cart.lines.slice();
      Cart.lines = Cart.lines.filter((x) => x.key !== editKey);
      if (Cart.add(read(), true)) dlg.close();
      else { Cart.lines = before; Cart.save(); }
    };
    refresh();
  };

  /** Draw the cart lines into a container (used by the wizard and the POS ticket). */
  Cart.renderLines = (box, opts) => {
    opts = opts || {};
    if (!Cart.lines.length) {
      box.innerHTML = "<div class='cart-empty'><div class='empty-icon'>" + App.icon("plus") + "</div><h3 class='serif'>" + App.esc(opts.emptyTitle || "Your cart is empty") +
        "</h3><p class='muted'>" + App.esc(opts.emptyText || "Tap + on anything on the menu to add it here.") + "</p></div>";
      return;
    }
    const probs = Cart.problems();
    box.innerHTML = Cart.lines.map((l) => {
      const p = menu[l.id];
      const bad = probs.find((x) => x.key === l.key || x.id === l.id);
      const warn = bad ? "<span class='warn-line bad'>" + App.icon("alert") + App.esc(bad.text) + "</span>"
        : (p.avail === "TAKES_LONGER" ? "<span class='warn-line'>" + App.icon("snow") + "Baked to order, about " + (p.bake || 20) + " min more</span>" : "");
      return "<div class='cart-line' data-key='" + App.esc(l.key) + "'>" +
        (opts.thumbs === false ? "" : "<span class='cart-thumb'><img src='" + App.esc(p.image) + "' alt=''></span>") +
        "<div><h3>" + (p.sizes.length || p.groups.length
          ? "<button type='button' class='line-edit' data-edit-line title='Change size or add-ons'>" + App.esc(p.name) + App.icon("chevron-down") + "</button>"
          : App.esc(p.name)) + "</h3><p class='opts'>" + App.esc(Cart.optionsText(l)) + "</p>" + warn + "</div>" +
        "<div class='cart-line-right'><strong class='tabular'>" + App.money(Cart.unitPrice(l) * l.qty) + "</strong>" +
        "<div class='qty'><button type='button' class='qty-less' data-dq='-1' aria-label='One less'>" + App.icon(l.qty === 1 ? "trash" : "minus") + "</button><span>" + l.qty + "</span><button type='button' class='qty-more' data-dq='1' aria-label='One more'>" + App.icon("plus") + "</button></div></div></div>";
    }).join("");
    box.querySelectorAll("[data-edit-line]").forEach((b) => b.addEventListener("click", () => {
      const l = Cart.lines.find((x) => x.key === b.closest("[data-key]").dataset.key);
      if (l) Cart.openPicker(l.id, l.key);
    }));
    box.querySelectorAll("[data-dq]").forEach((b) => b.addEventListener("click", () => {
      const key = b.closest("[data-key]").dataset.key;
      const l = Cart.lines.find((x) => x.key === key);
      if (l) Cart.setQty(key, l.qty + Number(b.dataset.dq));
    }));
  };

  /** Cart badges, "N in cart" chips on cards and the phone cart bar. */
  Cart.paint = () => {
    const n = Cart.count();
    document.querySelectorAll("[data-cart-count]").forEach((el) => { el.textContent = n; el.hidden = n === 0; });
    document.querySelectorAll("[data-cartbar]").forEach((bar) => {
      bar.hidden = n === 0;
      const t = bar.querySelector("[data-cartbar-text]");
      if (t) t.textContent = n + (n === 1 ? " item" : " items") + " · " + App.money(Cart.subtotal());
    });
    document.querySelectorAll(".pcard[data-product]").forEach((c) => {
      const q = Cart.qtyOf(Number(c.dataset.product));
      const less = c.querySelector("[data-less]");
      if (less) {
        // cards with a − / + stepper show the count between the buttons
        less.disabled = q === 0;
        const qv = c.querySelector("[data-qty-of]");
        qv.textContent = q; qv.hidden = q === 0;
        return;
      }
      let chip = c.querySelector(".pcard-incart");
      if (q && !chip) { chip = document.createElement("span"); chip.className = "pcard-incart"; c.querySelector(".pcard-photo").appendChild(chip); }
      if (chip) { chip.hidden = !q; chip.textContent = q + inWord; }
    });
  };

  Cart.load();
  Cart.onChange(Cart.paint);
  document.addEventListener("DOMContentLoaded", Cart.paint);
  window.addEventListener("storage", (e) => { if (e.key === storeKey) { Cart.load(); Cart.paint(); listeners.forEach((fn) => fn()); } });
})();
