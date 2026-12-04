/* ==========================================================================
   Ordering wizard in a pop-up, shared by the customer Order page and the staff POS.
   Customer: Cart → Your details → Payment → Order placed.   POS: Customer → Payment → Done.
   ========================================================================== */
(function () {
  "use strict";
  const W = (window.PAGE || {}).wizard;
  const dlg = document.getElementById("wizard");
  if (!W || !dlg || !window.Cart) return;
  const pos = W.mode === "pos";
  const STEPS = pos
    ? [{ key: "details", label: "Customer" }, { key: "pay", label: "Payment" }, { key: "done", label: "Done" }]
    : [{ key: "cart", label: "Cart" }, { key: "details", label: "Your details" }, { key: "pay", label: "Payment" }, { key: "done", label: "Order placed" }];
  let at = 0;
  let placed = null;
  let submitting = false;
  const st = { type: null, area: W.defaultArea || "MAP", lrnRoom: null, lrnBuilding: null, map: { ok: false } };
  const $ = (s) => dlg.querySelector(s);
  const $$ = (s) => Array.from(dlg.querySelectorAll(s));
  const err = $("[data-wiz-error]");
  const btnNext = $("[data-wiz-next]");
  const btnBack = $("[data-wiz-back]");

  // prefill the customer's own details
  if (W.me) {
    $("[data-w=first_name]").value = W.me.first_name || "";
    $("[data-w=last_name]").value = W.me.last_name || "";
    $("[data-w=contact_number]").value = W.me.contact_number || "";
  }

  // ---- step header ----
  const stepsBox = $("[data-wiz-steps]");
  const paintSteps = () => {
    stepsBox.innerHTML = STEPS.map((s, i) =>
      "<li class='" + (i < at || (placed && i === at) ? "is-done" : (i === at ? "is-current" : "is-later")) + "'" + (i === at ? " aria-current='step'" : "") + "><span class='n'>" +
      (i < at || (placed && i === at) ? App.icon("check") : i + 1) + "</span><span class='t'>" + App.esc(s.label) + "</span></li>").join("");
  };

  // ---- totals ----
  const fee = () => {
    if (st.type !== "DELIVERY") return 0;
    return st.area === "LRN" ? Number(W.fees.lrn || 0) : Number(W.fees.outside || 0);
  };
  const total = () => Math.round((Cart.subtotal() + fee()) * 100) / 100;
  const paintTotals = () => {
    if (placed) {
      $("[data-total]").textContent = App.money(placed.total);
      $("[data-total-label]").textContent = placed.order_number;
      return;
    }
    $("[data-total]").textContent = App.money(total());
    $("[data-total-label]").textContent = Cart.count() + (Cart.count() === 1 ? " item" : " items") + (fee() ? " + delivery" : "");
    const where = st.type === "DELIVERY"
      ? (st.area === "LRN" ? (st.lrnRoom ? st.lrnBuilding.code + " · " + st.lrnRoom.name : "Inside La Rose Noire") : (st.map.city || "Pampanga address"))
      : (st.type === "PICKUP" ? "Pick up at the counter" : (st.type === "DINE_IN" ? "Dine in at Passion" : "Choose how you'll get it"));
    $$("[data-summary]").forEach((box) => {
      box.innerHTML = "<h3>Order summary</h3>" +
        Cart.lines.map((l) => "<div class='sum-line'><span>" + l.qty + "× " + App.esc(Cart.menu[l.id].name) + "</span><span>" + App.money(Cart.unitPrice(l) * l.qty) + "</span></div>").join("") +
        "<div class='sum-line' style='margin-top:8px'><span class='muted'>Subtotal</span><span>" + App.money(Cart.subtotal()) + "</span></div>" +
        (st.type === "DELIVERY" ? "<div class='sum-line'><span class='muted'>Delivery</span><span>" + (fee() ? App.money(fee()) : "Free") + "</span></div>" : "") +
        "<div class='sum-line sum-total'><span>Total</span><span>" + App.money(total()) + "</span></div>" +
        "<p class='small muted' style='margin-top:10px;display:flex;gap:6px;align-items:center'>" + App.icon(st.type === "DELIVERY" ? "pin" : "check") + App.esc(where) + "</p>";
    });
    if (pos) paintChange();
  };

  // ---- cart pane ----
  const linesBox = $("[data-cart-lines]");
  // delivery fees and the Pampanga minimum, before checkout
  const feesBox = $("[data-cart-fees]");
  const paintFees = () => {
    if (!feesBox) return;
    const f = W.fees;
    const sub = Cart.subtotal();
    const rows = [];
    if (f.lrn_on) rows.push(["building", "Delivery inside La Rose Noire", Number(f.lrn) ? App.money(f.lrn) : "Free", ""]);
    if (f.outside_on) {
      const min = Number(f.min_outside || 0);
      const short = Math.round((min - sub) * 100) / 100;
      rows.push(["truck", "Delivery in Pampanga", App.money(f.outside),
        min ? (short > 0 ? "Add " + App.money(short) + " more to reach the " + App.money(min) + " minimum" : "Minimum of " + App.money(min) + " reached") : "", min && short > 0 ? "is-short" : "is-ok"]);
    }
    rows.push(["bag", "Pick up or dine in", "No fee", ""]);
    feesBox.hidden = !Cart.lines.length;
    feesBox.innerHTML = rows.map(([ic, label, price, note, cls]) =>
      "<div class='fee-row'>" + App.icon(ic) + "<span class='fee-label'>" + App.esc(label) + (note ? "<small class='" + (cls || "") + "'>" + App.esc(note) + "</small>" : "") + "</span><strong>" + App.esc(price) + "</strong></div>").join("");
  };
  const closedBox = $("[data-cart-closed]");
  if (closedBox && W.closed) {
    closedBox.hidden = false;
    closedBox.innerHTML = App.icon("clock") + "<span><strong>Passion is closed right now" + (W.closed.note ? " · " + App.esc(W.closed.note) : "") + ".</strong> " +
      (W.closed.when ? "Order ahead: we'll start on it when we open, " + App.esc(W.closed.when) + "." : "") + "</span>";
  }
  // Pampanga delivery has a minimum order: below it, that option (and Delivery itself, when nothing
  // else can be delivered) is grayed out, so nobody fills in an address only to be told no at the end
  const typeDelivery = $("input[name=w-type][value=DELIVERY]");
  const mapTab = $("[data-area=MAP]");
  const keep = (el) => { if (el && el.dataset.text === undefined) el.dataset.text = el.textContent; return el; };
  const typeSub = keep(typeDelivery && typeDelivery.closest(".choice").querySelector(".choice-sub"));
  const mapSub = keep(mapTab && mapTab.querySelector("small"));
  const paintDeliveryLimits = () => {
    if (!typeDelivery || placed) return;
    const f = W.fees;
    const min = Number(f.min_outside || 0);
    const short = Math.round((min - Cart.subtotal()) * 100) / 100;
    const below = !!f.outside_on && min > 0 && short > 0;
    const mapOff = !f.outside_on || below;
    const noneLeft = !f.lrn_on && mapOff;
    const addMore = "Add " + App.money(short) + " more (" + App.moneyShort(min) + " minimum)";
    if (mapTab) {
      mapTab.disabled = mapOff;
      mapTab.title = below ? "Pampanga deliveries start at " + App.moneyShort(min) : "";
      if (mapSub) mapSub.textContent = below ? "Pampanga · " + addMore : mapSub.dataset.text;
    }
    typeDelivery.disabled = noneLeft;
    typeDelivery.closest(".choice").title = below && noneLeft ? "Deliveries start at " + App.moneyShort(min) : "";
    if (typeSub) typeSub.textContent = !f.lrn_on && !f.outside_on ? "Paused today" : (below && noneLeft ? addMore : typeSub.dataset.text);
    if (noneLeft && st.type === "DELIVERY") {
      // the cart dropped below the minimum after Delivery was picked
      typeDelivery.checked = false;
      st.type = null;
      $("[data-delivery]").hidden = true;
    } else if (st.type === "DELIVERY" && st.area === "MAP" && mapOff) {
      showArea("LRN");
    }
  };

  const paintCart = () => {
    if (linesBox) Cart.renderLines(linesBox);
    paintFees();
    paintDeliveryLimits();
    const note = $("[data-cart-note-wrap]");
    if (note) note.hidden = !Cart.lines.length;
    paintTotals();
    if (STEPS[at] && STEPS[at].key === "cart") paintButtons();
  };
  Cart.onChange(() => { if (dlg.open && !placed) paintCart(); });

  // ---- order type & delivery area ----
  $$("input[name=w-type]").forEach((r) => r.addEventListener("change", () => {
    st.type = r.value;
    $("[data-delivery]").hidden = st.type !== "DELIVERY";
    if (st.type === "DELIVERY") showArea(st.area);
    const cash = $("[data-cash-sub]");
    if (cash) cash.textContent = st.type === "DELIVERY" ? "Pay the runner when it arrives" : (st.type === "PICKUP" ? "Pay at the counter when you pick it up" : "Pay at the counter");
    paintTotals(); err.textContent = "";
  }));
  let lrnApi = null;
  let mapApi = null;
  const showArea = (area) => {
    if ($("[data-area='" + area + "']").disabled) area = area === "MAP" ? "LRN" : "MAP";
    st.area = area;
    $$("[data-area]").forEach((b) => b.setAttribute("aria-pressed", b.dataset.area === area ? "true" : "false"));
    $$("[data-area-pane]").forEach((p) => { p.hidden = p.dataset.areaPane !== area; });
    if (area === "LRN" && !lrnApi) {
      lrnApi = LrnMap.mount($("[data-area-pane=LRN]"), W.lrn, {
        building: W.lrnDefault ? W.lrnDefault.building : null, room: W.lrnDefault ? W.lrnDefault.room : null,
        onPick: (room, b) => { st.lrnRoom = room; st.lrnBuilding = b; paintTotals(); err.textContent = ""; },
      });
      if (W.lrnDefault && W.lrnDefault.department) $("[data-w-dept]").value = W.lrnDefault.department;
    }
    if (area === "MAP" && !mapApi) {
      mapApi = Gmap.mount({
        mapEl: $("[data-gmap]"), searchEl: $("#w-search"), statusEl: $("[data-map-status]"), fallbackEl: $("[data-map-fallback]"),
        cityEl: $("[data-w-city]"), addressEl: $("[data-w-address]"), center: W.center, places: W.places,
        onChange: (m) => { st.map = m; paintTotals(); },
      });
    }
    paintTotals();
  };
  $$("[data-area]").forEach((b) => b.addEventListener("click", () => showArea(b.dataset.area)));

  // ---- POS cash ----
  const tendered = $("[data-w=amount_tendered]");
  function paintChange() {
    if (!tendered) return;
    const t = Number(tendered.value || 0);
    const box = $("[data-change]");
    box.textContent = t ? App.money(Math.max(0, t - total())) : "₱0.00";
    box.style.color = t && t < total() ? "var(--bad)" : "";
    const q = $("[data-quick-cash]");
    const tt = total();
    const notes = [tt, ...[50, 100, 200, 500, 1000, 2000].filter((n) => n > tt).slice(0, 3)];
    q.innerHTML = notes.map((n, i) => "<button type='button' class='btn btn-sm' data-cash='" + n + "'>" + (i === 0 ? "Exact " : "") + App.moneyShort(n) + "</button>").join("");
    q.querySelectorAll("[data-cash]").forEach((b) => b.onclick = () => { tendered.value = b.dataset.cash; paintChange(); });
  }
  if (tendered) tendered.addEventListener("input", paintChange);
  $$("input[name=w-pay]").forEach((r) => r.addEventListener("change", () => {
    const box = $("[data-cash-box]");
    if (box) box.hidden = r.value !== "CASH";
    const note = $("[data-paymongo-note]");
    if (note) note.hidden = r.value !== "PAYMONGO";
    paintButtons(); err.textContent = "";
  }));

  // ---- validation ----
  const val = (sel) => ($(sel) ? $(sel).value.trim() : "");
  const method = () => { const r = $("input[name=w-pay]:checked"); return r ? r.value : null; };
  const check = (key) => {
    if (key === "cart") {
      if (!Cart.lines.length) return "Your cart is empty.";
      const p = Cart.problems();
      if (p.length) return p[0].text;
    }
    if (key === "details") {
      if (pos && !Cart.lines.length) return "Add items to the ticket first.";
      const bad = App.checkFields($("[data-pane=details]") || document);   // names, mobile and address (rules in app.js)
      if (bad) return bad;
      if (!st.type) return "Choose dine in, pick up or delivery.";
      if (st.type === "DELIVERY") {
        if (st.area === "LRN") {
          if (!st.lrnRoom) return "Choose the building and room inside La Rose Noire.";
          if (!val("[data-w-dept]")) return "Type the department so the runner knows who to look for.";
        } else {
          if (!st.map.lat) return st.map.why || "Pin your delivery spot or choose your town.";
          if (!st.map.ok) return st.map.why || "We only deliver within Pampanga.";
          if (!val("[data-w-address]")) return "Type the house number and street so the runner can find you.";
          if (Cart.subtotal() < Number(W.fees.min_outside || 0)) return "Deliveries outside La Rose Noire start at " + App.moneyShort(W.fees.min_outside) + ". Add a little more or choose pick up.";
        }
      }
    }
    if (key === "pay") {
      if (!method()) return "Choose how " + (pos ? "they" : "you") + " will pay.";
      if (pos && method() === "CASH" && Number(tendered.value || 0) < total()) return "The cash received is less than the total.";
    }
    return null;
  };

  // ---- navigation ----
  const paintButtons = () => {
    const key = STEPS[at].key;
    btnBack.hidden = key === "done" && !pos;
    btnBack.textContent = key === "cart" ? "Keep shopping" : (key === "done" ? "Close" : (key === "details" && pos ? "Back to the ticket" : "Back"));
    if (key === "cart") btnNext.textContent = "Continue to details";
    else if (key === "details") btnNext.textContent = "Continue to payment";
    else if (key === "pay") {
      const m = method();
      btnNext.textContent = pos ? (m === "CASH" ? "Charge " + App.money(total()) : "Place order") : (m === "PAYMONGO" ? "Pay " + App.money(total()) + " with PayMongo" : "Place order");
    } else btnNext.textContent = pos ? "New order" : "Track my order";
    btnNext.disabled = (key === "cart" && !Cart.lines.length) || submitting;
  };
  const go = (i) => {
    at = Math.max(0, Math.min(STEPS.length - 1, i));
    const key = STEPS[at].key;
    $$("[data-pane]").forEach((p) => { p.hidden = p.dataset.pane !== key; });
    err.textContent = "";
    paintSteps(); paintButtons(); paintTotals();
    $(".wiz-body").scrollTop = 0;
    if (key === "cart") paintCart();
    if (key === "details") paintDeliveryLimits();
  };

  btnNext.addEventListener("click", async () => {
    const key = STEPS[at].key;
    if (key === "done") {
      if (pos) { location.reload(); return; }
      location.href = W.orderUrl + placed.order_id;
      return;
    }
    const problem = check(key);
    if (problem) { err.textContent = problem; return; }
    if (key === "pay") { await submit(); return; }
    go(at + 1);
  });
  btnBack.addEventListener("click", () => {
    const key = STEPS[at].key;
    if (key === "cart" || (pos && key === "details") || key === "done") { close(); return; }
    go(at - 1);
  });
  $("[data-wiz-close]").addEventListener("click", () => close());
  dlg.addEventListener("cancel", (e) => { e.preventDefault(); close(); });

  // ---- submit ----
  async function submit() {
    submitting = true; paintButtons();
    const m = method();
    const body = {
      action: "place",
      items: Cart.lines.map((l) => ({ product_id: l.id, qty: l.qty, size_id: l.size, addon_ids: l.addons, note: l.note })),
      first_name: val("[data-w=first_name]"), last_name: val("[data-w=last_name]"), contact_number: val("[data-w=contact_number]"),
      order_type: st.type, payment_method: m, customer_notes: val("[data-w=customer_notes]"),
    };
    if (pos) {
      const ch = $("input[name=w-channel]:checked");
      body.channel = ch ? ch.value : "WALK_IN";
      if (m === "CASH") body.amount_tendered = Number(tendered.value || 0);
    }
    if (st.type === "DELIVERY") {
      body.delivery = st.area === "LRN"
        ? { area: "LRN", room_id: st.lrnRoom.id, department: val("[data-w-dept]"), landmark: val("[data-w-lrn-landmark]") }
        : { area: "MAP", latitude: st.map.lat, longitude: st.map.lng, city: st.map.city, address: val("[data-w-address]"), landmark: val("[data-w-landmark]") };
    }
    btnNext.innerHTML = "Placing your order…";
    try {
      const res = await App.api(W.api, body);
      placed = res;
      Cart.clear();
      if (res.checkout_url) {
        showDone(true);
        setTimeout(() => { location.href = res.checkout_url; }, 900);
        return;
      }
      if (pos && res.status === "AWAITING_PAYMENT") { showQr(); return; }
      showDone(false);
    } catch (e) {
      err.textContent = e.message;
    } finally {
      submitting = false;
      paintButtons();
    }
  }

  /** View and download links for the receipt of the order just placed (staff copy at the POS). */
  function receiptLinks(staff) {
    const u = W.receiptUrl + placed.order_id + (staff ? "&copy=staff" : "");
    return "<a class='btn' href='" + App.esc(u) + "' target='_blank' rel='noopener'>View receipt</a>" +
      "<a class='btn' href='" + App.esc(u + "&download=1") + "' download>Download PDF</a>";
  }
  /** Receipt as two quiet links ("View receipt · Download PDF") for the customer's order-placed screen. */
  function receiptTextLinks() {
    const u = W.receiptUrl + placed.order_id;
    return "<p class='done-receipt'>" + App.icon("receipt") + "<a href='" + App.esc(u) + "' target='_blank' rel='noopener'>View receipt</a><span aria-hidden='true'>·</span>" +
      "<a href='" + App.esc(u + "&download=1") + "' download>Download PDF</a></p>";
  }

  /**
   * The customer's order status card on the order-placed screen: icon steps (not numbered, so it doesn't look
   * like the checkout steps), "Now" on the current one, what happens next, and where the order goes.
   */
  /**
   * A new order's progress, in the same markup and look as journey_html() in components/ui.php:
   * icon tiles, the first step current ("Now"), the rest still to come. withRated adds the optional Rated step.
   */
  function journeyHtml(type, withRated) {
    const ready = type === "DELIVERY" ? ["truck", "Out for delivery"] : (type === "PICKUP" ? ["bag", "Ready for pickup"] : ["table", "Ready to serve"]);
    const steps = [["receipt", "Order placed"], ["flame", "Preparing"], ready, ["check", "Complete"]].concat(withRated ? [["star", "Rated"]] : []);
    return "<ol class='journey journey-full'>" + steps.map(([ic, label], i) => {
      const state = i === 0 ? "current" : (ic === "star" ? "optional" : "todo");
      const sub = i === 0 ? "Now" : (ic === "star" ? "Optional" : "");
      return "<li class='jstep is-" + state + "'><span class='jdot'>" + App.icon(ic) + "</span><span class='jlabel'>" + label + (sub ? "<small>" + sub + "</small>" : "") + "</span></li>";
    }).join("") + "</ol>";
  }

  function statusCard() {
    const type = st.type;
    const track = journeyHtml(type, false);
    const closed = W.closed && W.closed.when;
    const next = closed
      ? "Passion is closed now. The scholars start preparing it when they open, " + App.esc(W.closed.when) + "."
      : "Next: the scholars start preparing it" + (placed.from_frozen ? ". Part of it is baked to order, so it takes a little longer." : ".");
    let where;
    if (type === "DELIVERY") {
      where = st.area === "LRN" && st.lrnRoom
        ? ["truck", "A runner brings it to " + st.lrnBuilding.code + " · " + st.lrnRoom.name + (($("[data-w-dept]") || {}).value ? " (" + $("[data-w-dept]").value.trim() + ")" : "") + "."]
        : ["truck", "A runner brings it to " + (st.map.address || st.map.city || "your pin in Pampanga") + "."];
    } else if (type === "PICKUP") where = ["bag", "Pick it up at the Passion counter when it's ready."];
    else where = ["table", "It's served at Passion when it's ready."];
    return "<section class='ostatus' aria-label='Order status'><h3>Order status</h3>" + track +
      "<p class='ostatus-next'>" + App.icon(closed ? "clock" : "flame") + "<span>" + next + "</span></p>" +
      "<p class='ostatus-where'>" + App.icon(where[0]) + "<span>" + App.esc(where[1]) + "</span></p></section>";
  }

  function showDone(toPaymongo) {
    const box = $("[data-pane=done]");
    const journey = journeyHtml(st.type, !pos);
    if (pos) {
      box.innerHTML = "<div class='done-mark'>" + App.icon("check") + "</div><h2>" + App.esc(placed.order_number) + " rung up</h2>" +
        (placed.change !== null && placed.change !== undefined ? "<p class='muted'>Give " + App.money(placed.change) + " change.</p>" : "<p class='muted'>" + (body_method() === "PAY_LATER" ? "Collect the payment on pickup or delivery." : "PayMongo confirmed the QR Ph payment.") + "</p>") +
        "<p class='muted'>It's in the Orders board as <strong>Order placed</strong>." + (placed.from_frozen ? " " + placed.from_frozen + " piece(s) come from frozen stock, so bake them first." : "") + "</p>" + journey +
        "<p class='done-actions'>" + receiptLinks(true) + "<a class='btn' href='" + App.esc(W.ordersUrl + placed.order_id) + "'>Open it on the Orders board</a></p>";
    } else if (toPaymongo) {
      box.innerHTML = "<div class='done-mark' style='background:var(--info-soft);color:var(--info)'>" + App.icon("check") + "</div><h2>Taking you to PayMongo…</h2>" +
        "<p class='muted'>Your order " + App.esc(placed.order_number) + " is placed as soon as PayMongo confirms the payment.</p>" + journey;
    } else {
      // checkout is over: the header drops the checkout steps and just says the order is placed
      stepsBox.hidden = true;
      $("#wiz-title").textContent = "Order placed";
      $("[data-wiz-sub]").textContent = "Thanks" + (W.me && W.me.first_name ? ", " + W.me.first_name : "") + "!";
      box.classList.add("done-customer");
      box.innerHTML = "<div class='done-mark'>" + App.icon("check") + "</div><h2>Order " + App.esc(placed.order_number) + " is placed</h2>" +
        "<p class='muted'>Track it and chat with the café from My orders.</p>" +
        statusCard() + receiptTextLinks() +
        "<div class='done-alerts' data-alerts-prompt data-alerts-big data-alerts-slim></div>";
      if (window.App && App.alerts) App.alerts.prompts();
    }
    go(STEPS.length - 1);
    btnNext.hidden = toPaymongo;
  }
  const body_method = () => method();

  // ---- POS: QR Ph through PayMongo, placed once PayMongo confirms ----
  function fakeQr(seed) {
    let h = 0;
    for (let i = 0; i < seed.length; i++) h = (h * 31 + seed.charCodeAt(i)) >>> 0;
    const rnd = () => { h ^= h << 13; h ^= h >>> 17; h ^= h << 5; return (h >>> 0) / 4294967296; };
    const n = 25;
    let cells = "";
    const finder = (x, y) => x < 7 && y < 7 || x >= n - 7 && y < 7 || x < 7 && y >= n - 7;
    for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) {
      if (finder(x, y)) continue;
      if (rnd() > 0.52) cells += "<rect x='" + x + "' y='" + y + "' width='1' height='1'/>";
    }
    const eye = (x, y) => "<rect x='" + (x + .5) + "' y='" + (y + .5) + "' width='6' height='6' fill='none' stroke='currentColor' stroke-width='1'/><rect x='" + (x + 2) + "' y='" + (y + 2) + "' width='3' height='3'/>";
    return "<svg class='qr-code' viewBox='-2 -2 29 29' role='img' aria-label='Payment QR code (test)'><rect x='-2' y='-2' width='29' height='29' fill='#fff'/><g fill='currentColor'>" +
      cells + eye(0, 0) + eye(n - 7, 0) + eye(0, n - 7) + "</g></svg>";
  }
  function showQr() {
    const box = $("[data-pane=done]");
    box.innerHTML = "<div class='qr-wait'><div class='qr-frame'>" + fakeQr(placed.order_number + (placed.qr_url || "")) + (W.testPay ? "<span class='qr-test'>Test</span>" : "") + "</div>" +
      "<div class='qr-copy'><h2>Scan to pay " + App.money(placed.total) + "</h2>" +
      "<p class='muted'>Ask the customer to scan this with GCash, Maya or any bank app that reads QR Ph. " + App.esc(placed.order_number) + " goes on the Orders board as soon as PayMongo confirms the payment.</p>" +
      "<p class='qr-status' data-qr-status><span class='spinner' aria-hidden='true'></span>Waiting for PayMongo…</p>" +
      (W.testPay ? "<div class='notice notice-warn'><span>Test mode: PayMongo keys aren't set yet, so this code can't really be paid. <button type='button' class='btn btn-sm' data-test-pay>Act as PayMongo: mark it paid</button></span></div>" : "") +
      "<p class='small' style='margin-top:12px'><button type='button' class='link-btn' data-qr-cancel>The customer won't pay? Cancel the order</button></p></div></div>";
    go(STEPS.length - 1);
    btnNext.hidden = true;
    btnBack.hidden = false;
    btnBack.textContent = "Close";
    let stop = false;
    const check = async () => {
      if (stop || !dlg.open) return;
      try {
        const r = await App.api(W.api, { action: "payment", order_id: placed.order_id });
        if (r.status === "PLACED") { stop = true; btnNext.hidden = false; showDone(false); return; }
        if (r.status === "CANCELLED") { stop = true; close(); return; }
      } catch (e) { /* try again */ }
      setTimeout(check, 3000);
    };
    setTimeout(check, 3000);
    const test = box.querySelector("[data-test-pay]");
    if (test) test.onclick = () => App.busy(test, async () => {
      try { await App.api(W.api, { action: "test_pay", order_id: placed.order_id }); stop = true; btnNext.hidden = false; showDone(false); }
      catch (e) { App.fail(e); }
    });
    box.querySelector("[data-qr-cancel]").onclick = async () => {
      const reason = await App.confirm({ title: "Cancel " + placed.order_number + "?", text: "The pieces go back to stock.", confirm: "Cancel order", danger: true,
        input: true, inputRequired: true, inputLabel: "Reason", inputPlaceholder: "e.g. Customer decided to pay in cash instead" });
      if (reason === null) return;
      try { await App.api("api/queue.php", { action: "cancel", order_id: placed.order_id, reason }); stop = true; App.flash(placed.order_number + " was cancelled."); close(); }
      catch (e) { App.fail(e); }
    };
  }

  // ---- open / close ----
  function open() {
    if (placed) return;
    if (!dlg.open) dlg.showModal();
    document.body.classList.add("wizard-open");
    go(0);
  }
  function close() {
    dlg.close();
    document.body.classList.remove("wizard-open");
    if (placed) location.reload();
  }
  window.Wizard = { open, close };
  document.addEventListener("click", (e) => { if (e.target.closest("[data-cart-open]")) { e.preventDefault(); open(); } });
  if (location.hash === "#cart") open();
  paintSteps();
})();
