/* ==========================================================================
   Passion core script: API calls, uploads, toasts, dialogs, the left-side nav,
   dropdowns, table tools, tabs.
   ========================================================================== */
(function () {
  "use strict";

  const App = {};
  window.App = App;

  App.url = (path) => (window.APP.base || "") + "/" + String(path).replace(/^\//, "");
  App.esc = (s) => String(s == null ? "" : s)
    .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
  App.money = (n) => "₱" + Number(n || 0).toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  App.moneyShort = (n) => { n = Number(n || 0); return "₱" + (Number.isInteger(n) ? n.toLocaleString("en-PH") : n.toLocaleString("en-PH", { minimumFractionDigits: 2, maximumFractionDigits: 2 })); };
  App.icon = (name) => {
    const p = {
      plus: '<path d="M12 5v14M5 12h14"/>', receipt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>', flame: '<path d="M12 21c-3.6 0-6-2.6-6-5.8 0-3.5 2.6-5 3.6-8.2 2.3 1.5 3.1 3.4 3.1 5.2 1-.8 1.7-2 1.8-3.4 2 1.7 3.5 4 3.5 6.4 0 3.2-2.4 5.8-6 5.8z"/>', table: '<path d="M3.5 9h17M6 9v10M18 9v10M4.5 9 6.5 5h11l2 4"/>', bag: '<path d="M5 8h14l-1 12.5H6z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/>', truck: '<path d="M3 6.5h11v10H3zM14 10h4l3 3.5v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>', bell: '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>', clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>', "arrow-right": '<path d="M4 12h15M13 6l6 6-6 6"/>', minus: '<path d="M5 12h14"/>', x: '<path d="M6 6l12 12M18 6 6 18"/>',
      check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>', snow: '<path d="M12 3v18M4.2 7.5l15.6 9M4.2 16.5l15.6-9"/><path d="m9.5 4.5 2.5 2 2.5-2M9.5 19.5l2.5-2 2.5 2"/>',
      alert: '<path d="M12 4 2.8 19.5h18.4z"/><path d="M12 10v4.5M12 17.2v.3"/>', pin: '<path d="M12 21s-6.5-6.2-6.5-11a6.5 6.5 0 0 1 13 0c0 4.8-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
      "chevron-left": '<path d="m14.5 5.5-6.5 6.5 6.5 6.5"/>', chat: '<path d="M4.5 5.5h15v10h-9l-4.5 3.5v-3.5h-1.5z"/><path d="M8.5 9.5h7M8.5 12.5h4.5"/>', send: '<path d="M4 12 20 4l-4 16-4-7z"/><path d="m12 13 8-9"/>',
      star: '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.8z"/>', trash: '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/>',
      upload: '<path d="M12 16V4.5M7.5 9 12 4.5 16.5 9M5 19.5h14"/>', image: '<rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="m20.5 16-5-5-8 8"/>',
      "chevron-up": '<path d="m5.5 14.5 6.5-6.5 6.5 6.5"/>', "chevron-down": '<path d="m5.5 9.5 6.5 6.5 6.5-6.5"/>', building: '<path d="M4.5 20.5V5l8-2v17.5M12.5 8.5l7 2v10"/><path d="M3 20.5h18"/>',
    }[name] || '<circle cx="12" cy="12" r="8"/>';
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p + "</svg>";
  };

  async function handle(res) {
    let data = null;
    try { data = await res.json(); } catch (e) { /* not JSON */ }
    if (!data) throw new Error("The server sent an unexpected reply (" + res.status + ").");
    if (!data.ok) {
      if (res.status === 401) setTimeout(() => location.reload(), 1200);
      throw new Error(data.error || "That didn't work.");
    }
    return data;
  }

  /** POST JSON to an API endpoint. Resolves with the JSON body, rejects with a readable Error. */
  App.api = async (path, body) => {
    let res;
    try {
      res = await fetch(App.url(path), {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": window.APP.csrf, Accept: "application/json" },
        body: JSON.stringify(body || {}),
      });
    } catch (e) { throw new Error("Can't reach the server. Check that XAMPP's Apache is running."); }
    return handle(res);
  };

  /** Upload one file (kind: image | video). Resolves with { path }. */
  App.upload = async (file, kind, module) => {
    const fd = new FormData();
    fd.append("file", file);
    fd.append("kind", kind || "image");
    fd.append("module", module || "Home page");
    let res;
    try {
      res = await fetch(App.url("api/upload.php"), { method: "POST", credentials: "same-origin", headers: { "X-CSRF-Token": window.APP.csrf, Accept: "application/json" }, body: fd });
    } catch (e) { throw new Error("Can't reach the server. Check that XAMPP's Apache is running."); }
    return handle(res);
  };

  // ---------- toasts ----------
  App.toast = (message, type) => {
    const box = document.getElementById("toasts");
    if (!box) return;
    const el = document.createElement("div");
    el.className = "toast" + (type === "error" ? " toast-error" : "");
    el.setAttribute("role", type === "error" ? "alert" : "status");
    el.innerHTML = "<span>" + App.esc(message) + "</span><button class='toast-close' aria-label='Dismiss'>×</button>";
    el.querySelector("button").onclick = () => el.remove();
    box.appendChild(el);
    setTimeout(() => el.remove(), type === "error" ? 7000 : 4200);
  };
  App.flash = (message, type) => { try { sessionStorage.setItem("passion.flash", JSON.stringify({ message, type: type || "success" })); } catch (e) { /* off */ } };
  App.reloadWith = (message) => { App.flash(message); location.reload(); };
  App.goWith = (url, message) => { App.flash(message); location.href = url; };
  App.fail = (err) => App.toast(err && err.message ? err.message : String(err), "error");

  // ---------- dialogs ----------
  App.dialog = ({ title, wide, body, actions, autofocus, className }) => {
    const d = document.createElement("dialog");
    d.className = "dialog" + (wide ? " dialog-wide" : "") + (className ? " " + className : "");
    d.innerHTML =
      "<form method='dialog' class='dialog-form' novalidate>" +
      "<div class='dialog-head'><h2>" + App.esc(title) + "</h2><button type='button' class='icon-btn' data-close aria-label='Close'>" + App.icon("x") + "</button></div>" +
      "<div class='dialog-body'></div><div class='dialog-foot'></div></form>";
    const bodyEl = d.querySelector(".dialog-body");
    const footEl = d.querySelector(".dialog-foot");
    if (typeof body === "string") bodyEl.innerHTML = body; else if (body) bodyEl.appendChild(body);
    (actions || []).forEach((a) => footEl.insertAdjacentHTML("beforeend", a));
    if (!actions || !actions.length) footEl.remove();
    document.body.appendChild(d);
    const close = () => { d.close(); d.remove(); };
    d.querySelector("[data-close]").onclick = close;
    d.addEventListener("cancel", (e) => { e.preventDefault(); close(); });
    d.showModal();
    const first = d.querySelector(".dialog-body input:not([type=hidden]):not([type=radio]):not([type=checkbox]):not([type=file]), .dialog-body select, .dialog-body textarea");
    if (first && autofocus !== false) first.focus();
    else { const h = d.querySelector(".dialog-head h2"); h.setAttribute("tabindex", "-1"); h.focus(); }
    return { dialog: d, form: d.querySelector("form"), body: bodyEl, foot: footEl, close };
  };

  App.confirm = ({ title, text, confirm, danger, input, inputLabel, inputRequired, inputPlaceholder }) => new Promise((resolve) => {
    const body = "<p class='muted'>" + App.esc(text || "") + "</p>" +
      (input ? "<div class='field' style='margin-top:14px'><label for='confirm-input'>" + App.esc(inputLabel || "") + "</label>" +
        "<textarea class='textarea' id='confirm-input' rows='2' placeholder='" + App.esc(inputPlaceholder || "") + "'></textarea></div>" : "") +
      "<p class='form-error' style='margin-top:10px'></p>";
    const dlg = App.dialog({ title, body, autofocus: !!input,
      actions: ["<button type='button' class='btn' data-cancel>Go back</button>",
        "<button type='submit' class='btn " + (danger ? "btn-danger" : "btn-primary") + "' data-ok>" + App.esc(confirm || "Confirm") + "</button>"] });
    let done = false;
    const finish = (v) => { if (!done) { done = true; dlg.close(); resolve(v); } };
    dlg.foot.querySelector("[data-cancel]").onclick = () => finish(input ? null : false);
    dlg.dialog.querySelector("[data-close]").onclick = () => finish(input ? null : false);
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      if (input) {
        const v = dlg.body.querySelector("textarea").value.trim();
        if (inputRequired && !v) { dlg.body.querySelector(".form-error").textContent = (inputLabel || "This") + " is required."; return; }
        finish(v);
      } else finish(true);
    };
  });

  App.busy = async (btn, fn) => {
    if (btn) { btn.disabled = true; btn.dataset.label = btn.innerHTML; btn.innerHTML = "Working…"; }
    try { return await fn(); }
    finally { if (btn && document.body.contains(btn)) { btn.disabled = false; btn.innerHTML = btn.dataset.label; } }
  };

  /** Read a form into an object; checkboxes with the same name become arrays. */
  App.formData = (form) => {
    const out = {};
    form.querySelectorAll("input, select, textarea").forEach((el) => {
      if (!el.name || el.disabled) return;
      if (el.type === "checkbox") {
        if (el.dataset.single !== undefined) { out[el.name] = el.checked ? 1 : 0; return; }
        out[el.name] = out[el.name] || [];
        if (el.checked) out[el.name].push(el.value);
      } else if (el.type === "radio") {
        if (el.checked) out[el.name] = el.value;
      } else out[el.name] = el.value;
    });
    return out;
  };

  // ---------- left-side navigation ----------
  const html = document.documentElement;
  document.querySelectorAll("[data-nav-collapse]").forEach((b) => b.addEventListener("click", () => {
    const next = html.dataset.nav === "collapsed" ? "expanded" : "collapsed";
    html.dataset.nav = next;
    try { localStorage.setItem("passion.nav", next); } catch (e) { /* off */ }
  }));
  const openNav = (open) => {
    document.body.classList.toggle("nav-open", open);
    document.querySelectorAll("[data-nav-open]").forEach((b) => b.setAttribute("aria-expanded", open ? "true" : "false"));
  };
  document.querySelectorAll("[data-nav-open]").forEach((b) => b.addEventListener("click", () => openNav(true)));
  document.querySelectorAll("[data-nav-close]").forEach((b) => b.addEventListener("click", () => openNav(false)));
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") openNav(false); });
  document.querySelectorAll(".sidenav [data-cart-open]").forEach((b) => b.addEventListener("click", () => openNav(false)));

  // Cart item in the panel: how many things the customer has in their cart (saved in this browser)
  const cartKey = "passion.cart." + ((window.APP && window.APP.user) || "guest");
  const paintCartBadge = () => {
    let n = 0;
    try { n = JSON.parse(localStorage.getItem(cartKey) || "[]").reduce((s, l) => s + (Number(l.qty) || 0), 0); } catch (e) { n = 0; }
    document.querySelectorAll("[data-cart-badge]").forEach((el) => { el.textContent = n > 99 ? "99+" : n; el.hidden = n === 0; });
    document.querySelectorAll(".navlink-cart").forEach((el) => {
      el.classList.toggle("has-items", n > 0);
      el.title = n ? "Cart · " + n + (n === 1 ? " item" : " items") : "Cart";
    });
  };
  paintCartBadge();
  window.addEventListener("storage", (e) => { if (e.key === cartKey) paintCartBadge(); });
  window.addEventListener("cart:change", paintCartBadge);

  // ---------- schedule cells that change as the clock passes ----------
  // A shift shows "On shift now" once it starts and, for admins, a Rate button as soon as it ends (no reload needed).
  const liveShifts = Array.from(document.querySelectorAll("[data-live-shift]"));
  if (liveShifts.length) {
    const loaded = Date.now();
    const tick = () => {
      const gone = (Date.now() - loaded) / 1000;
      let newlyEnded = 0;
      liveShifts.forEach((el) => {
        if (el.dataset.done) return;
        if (gone >= Number(el.dataset.endsIn)) {
          el.dataset.done = "1";
          const cell = el.closest(".duty");
          if (cell) cell.classList.add("is-ended");
          if (el.dataset.rateId) {
            const b = document.createElement("button");
            b.type = "button"; b.className = "rate-pill";
            b.dataset.grade = el.dataset.rateId; b.dataset.who = el.dataset.who; b.dataset.day = el.dataset.day;
            b.innerHTML = App.icon("star") + "Rate";
            el.replaceWith(b);
            newlyEnded++;
          } else el.remove();
        } else if (gone >= Number(el.dataset.startsIn) && !el.hidden) {
          el.textContent = "On shift now";
        }
      });
      if (newlyEnded) {
        const c = document.querySelector("[data-to-rate]");
        if (c) {
          const n = Number(c.dataset.toRate) + newlyEnded;
          c.dataset.toRate = n;
          c.innerHTML = "<strong>" + n + " finished shift" + (n === 1 ? "" : "s") + " to rate</strong>";
        }
      }
    };
    tick();
    setInterval(tick, 20000);
  }

  // public header menu (phones)
  document.querySelectorAll("[data-pubnav-toggle]").forEach((b) => b.addEventListener("click", () => {
    const open = document.body.classList.toggle("pubnav-open");
    b.setAttribute("aria-expanded", open ? "true" : "false");
  }));
  document.querySelectorAll(".pubnav a").forEach((a) => a.addEventListener("click", () => document.body.classList.remove("pubnav-open")));

  // ---------- dropdowns ----------
  document.addEventListener("click", (e) => {
    document.querySelectorAll("details.dropdown[open]").forEach((d) => { if (!d.contains(e.target)) d.removeAttribute("open"); });
  });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") document.querySelectorAll("details.dropdown[open]").forEach((d) => d.removeAttribute("open")); });

  // ---------- order alerts (customers) ----------
  // Every 15 s (1 min while the tab is in the background) ask for notifications newer than the last one seen.
  // A new one plays a short chime, shows a toast, updates the bell, and, with permission and the tab in the
  // background, shows a system notification. Pop-up notifications need https or localhost.
  App.alerts = (function () {
    const bell = document.querySelector("[data-notif-watch]");
    const canPopup = "Notification" in window && window.isSecureContext;
    const soundKey = "passion.alertSound";
    const soundOn = () => { try { return localStorage.getItem(soundKey) !== "off"; } catch (e) { return true; } };
    let audio = null;
    function chime() {
      if (!soundOn()) return;
      try {
        audio = audio || new (window.AudioContext || window.webkitAudioContext)();
        const t = audio.currentTime;
        [[880, 0], [1318.5, 0.16]].forEach(([f, at]) => {
          const o = audio.createOscillator();
          const g = audio.createGain();
          o.type = "sine"; o.frequency.value = f;
          g.gain.setValueAtTime(0.0001, t + at);
          g.gain.exponentialRampToValueAtTime(0.25, t + at + 0.02);
          g.gain.exponentialRampToValueAtTime(0.0001, t + at + 0.45);
          o.connect(g).connect(audio.destination);
          o.start(t + at); o.stop(t + at + 0.5);
        });
      } catch (e) { /* no sound available */ }
      if (navigator.vibrate) navigator.vibrate([120, 80, 120]);
    }
    // browsers only allow sound after the person has used the page once
    document.addEventListener("pointerdown", () => { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === "suspended") audio.resume(); } catch (e) { /* ignore */ } }, { once: true });

    function prompts() {
      document.querySelectorAll("[data-alerts-prompt]").forEach((box) => {
        if (!canPopup || Notification.permission !== "default") { box.innerHTML = ""; box.hidden = true; return; }
        box.hidden = false;
        const big = box.hasAttribute("data-alerts-big");
        const slim = box.hasAttribute("data-alerts-slim");
        box.innerHTML = (big ? "<p>" + App.icon("bell") + "<span>" + (slim ? "Get notified when it's ready, even with this tab in the background." : "Get a notification when your order is ready, even with this tab in the background.") + "</span></p>" : "") +
          "<button type='button' class='btn " + (big && !slim ? "btn-primary" : "btn-sm") + "' data-alerts-on>" + (big ? "" : App.icon("bell")) + "Turn on order alerts</button>";
        box.querySelector("[data-alerts-on]").onclick = async () => {
          try {
            const r = await Notification.requestPermission();
            App.toast(r === "granted" ? "Order alerts are on. We'll let you know when your order moves along." : "Alerts stay off. You can turn them on in your browser's site settings.");
          } catch (e) { /* ignore */ }
          prompts();
        };
      });
    }

    function show(n) {
      const P = window.PAGE || {};
      chime();
      const here = P.order && n.order_id === P.order.id;   // the order page reloads itself with its own message
      if (!here) App.toast(n.title + ": " + n.message);
      if (canPopup && Notification.permission === "granted" && document.hidden) {
        try {
          const pop = new Notification(n.title, { body: n.message, tag: "passion-order-" + (n.order_id || n.id), icon: App.url("assets/images/favicon.svg") });
          pop.onclick = () => { window.focus(); if (n.url && n.url !== "#") location.href = n.url; pop.close(); };
        } catch (e) { /* ignore */ }
      }
      const list = document.querySelector("[data-notif-list]");
      if (list) {
        const empty = list.querySelector(".notif-empty");
        if (empty) empty.remove();
        list.insertAdjacentHTML("afterbegin", "<a class='notif-item is-unread' href='" + App.esc(n.url) + "'><strong>" + App.esc(n.title) + "</strong><span>" + App.esc(n.message) + "</span><small>" + App.esc(n.time) + "</small></a>");
      }
    }

    function start() {
      if (!bell) return;
      const sound = document.querySelector("[data-alert-sound]");
      if (sound) {
        sound.checked = soundOn();
        sound.addEventListener("change", () => { try { localStorage.setItem(soundKey, sound.checked ? "on" : "off"); } catch (e) { /* ignore */ } });
      }
      let last = Number(bell.dataset.notifLast || 0);
      let timer = null;
      const poll = async () => {
        clearTimeout(timer);
        try {
          const r = await App.api("api/account.php", { action: "poll_notifications", after: last });
          r.items.forEach((n) => { last = Math.max(last, n.id); show(n); });
          const sum = bell.querySelector("summary");
          let dot = sum.querySelector(".count-dot");
          if (r.unread && !dot) { dot = document.createElement("span"); dot.className = "count-dot"; sum.appendChild(dot); }
          if (dot) { if (r.unread) dot.textContent = r.unread > 9 ? "9+" : r.unread; else dot.remove(); }
        } catch (e) { /* signed out or offline: try again later */ }
        timer = setTimeout(poll, document.hidden ? 60000 : 15000);
      };
      timer = setTimeout(poll, 15000);
      document.addEventListener("visibilitychange", () => { if (!document.hidden) poll(); });
      prompts();
    }
    return { start, prompts, chime };
  })();
  App.alerts.start();

  document.querySelectorAll("[data-read-all]").forEach((b) => b.addEventListener("click", async (e) => {
    e.preventDefault();
    try {
      await App.api("api/account.php", { action: "read_notifications" });
      document.querySelectorAll(".notif-item.is-unread").forEach((n) => n.classList.remove("is-unread"));
      document.querySelectorAll(".notif .count-dot").forEach((n) => n.remove());
      b.remove();
    } catch (err) { App.fail(err); }
  }));

  // ---------- table search, filters and paging ----------
  function applyTable(table) {
    const q = (document.querySelector("[data-search='#" + table.id + "']") || {}).value || "";
    const filters = Array.from(document.querySelectorAll("[data-filter='#" + table.id + "']"));
    const needle = q.trim().toLowerCase();
    const rows = Array.from(table.tBodies[0] ? table.tBodies[0].rows : []).filter((r) => !r.classList.contains("no-rows") && !r.classList.contains("detail-row"));
    const matched = rows.filter((r) => {
      if (needle && !r.textContent.toLowerCase().includes(needle)) return false;
      return filters.every((f) => !f.value || (r.dataset[f.dataset.key] || "").split(" ").includes(f.value));
    });
    const size = Number(table.dataset.pageSize || 0);
    const pageCount = size ? Math.max(1, Math.ceil(matched.length / size)) : 1;
    const page = Math.min(Number(table.dataset.page || 1), pageCount);
    table.dataset.page = page;
    rows.forEach((r) => { r.hidden = true; const d = r.nextElementSibling; if (d && d.classList.contains("detail-row")) d.hidden = true; });
    matched.forEach((r, i) => {
      r.hidden = size ? (i < (page - 1) * size || i >= page * size) : false;
      const d = r.nextElementSibling;
      if (d && d.classList.contains("detail-row")) d.hidden = r.hidden || d.dataset.open !== "1";
    });
    let empty = table.querySelector("tr.no-rows");
    if (!matched.length) {
      if (!empty) {
        empty = document.createElement("tr");
        empty.className = "no-rows";
        empty.innerHTML = "<td colspan='" + (table.tHead ? table.tHead.rows[0].cells.length : 1) + "' class='muted' style='text-align:center;padding:28px'>Nothing matches. Clear the search or filters.</td>";
        table.tBodies[0].appendChild(empty);
      }
      empty.hidden = false;
    } else if (empty) empty.hidden = true;
    const pager = document.querySelector("[data-pager='#" + table.id + "']");
    if (pager) {
      pager.innerHTML = size && matched.length > size
        ? "<span class='muted small'>" + ((page - 1) * size + 1) + "–" + Math.min(page * size, matched.length) + " of " + matched.length + "</span>" +
          "<div class='row'><button class='btn btn-sm' data-p='-1' " + (page <= 1 ? "disabled" : "") + ">Previous</button>" +
          "<button class='btn btn-sm' data-p='1' " + (page >= pageCount ? "disabled" : "") + ">Next</button></div>"
        : (matched.length ? "<span class='muted small'>" + matched.length + " " + (matched.length === 1 ? "row" : "rows") + "</span>" : "");
      pager.querySelectorAll("[data-p]").forEach((b) => b.onclick = () => { table.dataset.page = page + Number(b.dataset.p); applyTable(table); });
    }
  }
  App.applyTable = applyTable;
  document.querySelectorAll("table[id]").forEach((t) => {
    const tools = document.querySelector("[data-search='#" + t.id + "'], [data-filter='#" + t.id + "'], [data-pager='#" + t.id + "']");
    if (!tools) return;
    document.querySelectorAll("[data-search='#" + t.id + "']").forEach((i) => i.addEventListener("input", () => { t.dataset.page = 1; applyTable(t); }));
    document.querySelectorAll("[data-filter='#" + t.id + "']").forEach((s) => s.addEventListener("change", () => { t.dataset.page = 1; applyTable(t); }));
    applyTable(t);
  });

  // ---------- tabs ----------
  document.querySelectorAll("[data-tabs]").forEach((tabs) => {
    const scope = tabs.closest("[data-tab-scope]") || document;
    const buttons = tabs.querySelectorAll("[data-tab]");
    const show = (name, push) => {
      buttons.forEach((b) => { b.classList.toggle("is-active", b.dataset.tab === name); b.setAttribute("aria-selected", b.dataset.tab === name ? "true" : "false"); });
      scope.querySelectorAll("[data-panel]").forEach((p) => { p.hidden = p.dataset.panel !== name; });
      if (push) { try { history.replaceState(null, "", "#tab-" + name); } catch (e) { /* ignore */ } }
    };
    buttons.forEach((b) => b.addEventListener("click", () => show(b.dataset.tab, true)));
    const fromHash = location.hash.replace(/^#tab-/, "");
    show(Array.from(buttons).some((b) => b.dataset.tab === fromHash) ? fromHash : buttons[0].dataset.tab, false);
  });

  // ---------- flashes ----------
  document.addEventListener("DOMContentLoaded", () => {
    (window.FLASHES || []).forEach((f) => App.toast(f.message, f.type));
    try {
      const f = JSON.parse(sessionStorage.getItem("passion.flash") || "null");
      if (f) { sessionStorage.removeItem("passion.flash"); App.toast(f.message, f.type); }
    } catch (e) { /* ignore */ }
  });
})();
