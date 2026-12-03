/* ==========================================================================
   Passion core script: API calls, uploads, toasts, dialogs, the left-side nav,
   dropdowns, table tools, tabs.
   ========================================================================== */
(function () {
  "use strict";

  const App = {};
  window.App = App;
  // animations run only when the device allows motion (styles/motion.css follows the same setting)
  App.motion = !(window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches);

  // ---------- pop-ups close with a short animation ----------
  // Every <dialog> on the site (App.dialog, the order wizard, chat, the order pop-up…) shrinks away instead of vanishing.
  if (window.HTMLDialogElement && App.motion) {
    const nativeClose = HTMLDialogElement.prototype.close;
    HTMLDialogElement.prototype.close = function (value) {
      if (!this.open || this.classList.contains("is-closing") || !this.isConnected) return nativeClose.call(this, value);
      this.classList.add("is-closing");
      setTimeout(() => { this.classList.remove("is-closing"); if (this.open) nativeClose.call(this, value); }, 150);
    };
    // opening it again while it is still closing: finish the close first
    const nativeShow = HTMLDialogElement.prototype.showModal;
    HTMLDialogElement.prototype.showModal = function () {
      if (this.classList.contains("is-closing")) { this.classList.remove("is-closing"); if (this.open) nativeClose.call(this); }
      return nativeShow.call(this);
    };
  }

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
      edit: '<path d="M4 20h4l10.5-10.5-4-4L4 16z"/><path d="m13 7 4 4"/>', star: '<path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8L3.5 9.7l5.9-.8z"/>', trash: '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/>',
      upload: '<path d="M12 16V4.5M7.5 9 12 4.5 16.5 9M5 19.5h14"/>', image: '<rect x="3.5" y="5" width="17" height="14" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="m20.5 16-5-5-8 8"/>',
      "chevron-up": '<path d="m5.5 14.5 6.5-6.5 6.5 6.5"/>', "chevron-down": '<path d="m5.5 9.5 6.5 6.5 6.5-6.5"/>', building: '<path d="M4.5 20.5V5l8-2v17.5M12.5 8.5l7 2v10"/><path d="M3 20.5h18"/>',
    }[name] || '<circle cx="12" cy="12" r="8"/>';
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p + "</svg>";
  };

  async function handle(res) {
    let data = null;
    const text = await res.text().catch(() => "");
    try { data = JSON.parse(text); } catch (e) {
      // the server may have added text before or after the JSON (a PHP warning, a log line): find the JSON reply in
      // it, and log the whole thing for whoever debugs it
      const at = text.indexOf('{"ok"');
      for (let end = text.lastIndexOf("}"); at >= 0 && end > at && !data; end = text.lastIndexOf("}", end - 1)) {
        try { data = JSON.parse(text.slice(at, end + 1)); } catch (e2) { /* try a shorter piece */ }
      }
      console.error("Unexpected reply from the server (" + res.status + "):", text.slice(0, 1500));
    }
    if (!data) throw new Error("The server sent an unexpected reply (" + res.status + ").");
    if (!data.ok) {
      if (res.status === 401) setTimeout(() => location.reload(), 1200);
      throw new Error(data.error || "That didn't work.");
    }
    return data;
  }

  /** POST JSON to an API endpoint. Resolves with the JSON body, rejects with a readable Error. */
  // ---------- loading state: the button that started a request shows a spinner until it answers (App.spin) ----------
  // A click (or a dialog's submit button) in the last half second "owns" the next request. Background polls
  // have no recent click, so they never touch a button.
  let lastPress = null;
  const remember = (el) => { if (el) lastPress = { el, at: Date.now() }; };
  document.addEventListener("click", (e) => remember(e.target.closest("button, .btn, [role=button]")), true);
  document.addEventListener("submit", (e) => remember(e.submitter || (e.target.querySelector && e.target.querySelector("[type=submit]"))), true);
  App.spin = (el, on) => {
    if (!el) return;
    if (on) {
      if (el.classList.contains("is-busy")) return;
      el.dataset.wasDisabled = el.disabled ? "1" : "";
      el.classList.add("is-busy");
      el.setAttribute("aria-busy", "true");
      if ("disabled" in el) el.disabled = true;
    } else {
      el.classList.remove("is-busy");
      el.removeAttribute("aria-busy");
      if ("disabled" in el) el.disabled = el.dataset.wasDisabled === "1";
    }
  };
  App.api = async (path, body) => {
    const press = lastPress && Date.now() - lastPress.at < 600 && lastPress.el.isConnected && !lastPress.el.classList.contains("is-busy") ? lastPress.el : null;
    lastPress = null;
    // only show the spinner when the answer is slow, so quick actions don't flicker
    const slow = press ? setTimeout(() => App.spin(press, true), 180) : 0;
    let res;
    try {
      res = await fetch(App.url(path), {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": window.APP.csrf, Accept: "application/json" },
        body: JSON.stringify(body || {}),
      });
      return await handle(res);
    } catch (e) {
      if (!res) throw new Error("Can't reach the server. Check that XAMPP's Apache is running.");
      throw e;
    } finally {
      clearTimeout(slow);
      if (press) App.spin(press, false);
    }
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

  // ---------- page changes: a thin bar along the top while the next page loads; Sign in / Save buttons spin ----------
  const navbar = document.createElement("div");
  navbar.className = "navprogress";
  navbar.setAttribute("aria-hidden", "true");
  document.body.appendChild(navbar);
  const leaving = () => { navbar.classList.remove("is-on"); void navbar.offsetWidth; navbar.classList.add("is-on"); };
  document.addEventListener("click", (e) => {
    const a = e.target.closest("a[href]");
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (a.target && a.target !== "_self" || a.hasAttribute("download") || a.dataset.export !== undefined) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || /\/api\//.test(u.pathname) || (u.pathname === location.pathname && u.search === location.search && u.hash)) return;
    leaving();
  });
  document.addEventListener("submit", (e) => {
    const f = e.target;
    if (e.defaultPrevented || f.method === "dialog" || f.hasAttribute("data-no-busy")) return;
    // let any page script cancel the submit first, then mark it
    setTimeout(() => {
      if (e.defaultPrevented) return;
      leaving();
      App.spin(e.submitter || f.querySelector("[type=submit]"), true);
    }, 0);
  });
  // Back/forward from the cache: clear any spinner left from leaving
  window.addEventListener("pageshow", (e) => {
    if (!e.persisted) return;
    navbar.classList.remove("is-on");
    document.querySelectorAll(".is-busy").forEach((b) => App.spin(b, false));
  });

  // ---------- toasts ----------
  App.toast = (message, type) => {
    const box = document.getElementById("toasts");
    if (!box) return;
    const el = document.createElement("div");
    el.className = "toast" + (type === "error" ? " toast-error" : "");
    el.setAttribute("role", type === "error" ? "alert" : "status");
    el.innerHTML = "<span>" + App.esc(message) + "</span><button class='toast-close' aria-label='Dismiss'>×</button>";
    const leave = () => { if (!App.motion) { el.remove(); return; } el.classList.add("is-leaving"); setTimeout(() => el.remove(), 200); };
    el.querySelector("button").onclick = leave;
    box.appendChild(el);
    setTimeout(leave, type === "error" ? 7000 : 4200);
  };
  App.flash = (message, type) => { try { sessionStorage.setItem("passion.flash", JSON.stringify({ message, type: type || "success" })); } catch (e) { /* off */ } };
  App.reloadWith = (message) => { App.flash(message); location.reload(); };
  App.goWith = (url, message) => { App.flash(message); location.href = url; };
  App.fail = (err) => App.toast(err && err.message ? err.message : String(err), "error");

  // ---------- drag to reorder (mouse, pen and touch) ----------
  // App.sortable(list, { item: ".row", handle: "[data-drag]", onEnd: (items) => {} }): drag an item by its handle;
  // the others make room as it moves. onEnd gets the items in their new order (only when the order changed).
  App.sortable = (list, opts) => {
    list.addEventListener("pointerdown", (e) => {
      const handle = e.target.closest(opts.handle);
      if (!handle || e.button > 0) return;
      const item = handle.closest(opts.item);
      if (!item || item.parentElement !== list) return;
      e.preventDefault();
      const before = [...list.children].indexOf(item);
      item.classList.add("is-dragging");
      list.classList.add("is-sorting");
      const move = (ev) => {
        const siblings = [...list.querySelectorAll(":scope > " + opts.item)].filter((x) => x !== item);
        let target = null;
        for (const s of siblings) {
          const r = s.getBoundingClientRect();
          if (ev.clientY < r.top + r.height / 2) { target = s; break; }
        }
        if (target !== item.nextElementSibling || (!target && list.lastElementChild !== item)) {
          if (target) list.insertBefore(item, target); else list.appendChild(item);
        }
        // keep the dragged item in view near the edges
        if (ev.clientY < 70) window.scrollBy(0, -12); else if (ev.clientY > innerHeight - 70) window.scrollBy(0, 12);
      };
      // listen on the document: moving the item in the page would drop a pointer capture on the handle
      const end = () => {
        document.removeEventListener("pointermove", move);
        document.removeEventListener("pointerup", end);
        document.removeEventListener("pointercancel", end);
        item.classList.remove("is-dragging");
        list.classList.remove("is-sorting");
        if ([...list.children].indexOf(item) !== before && opts.onEnd) opts.onEnd([...list.querySelectorAll(":scope > " + opts.item)]);
      };
      document.addEventListener("pointermove", move);
      document.addEventListener("pointerup", end);
      document.addEventListener("pointercancel", end);
    });
  };

  // ---------- layout switcher (Board / List / Table / Cards), like Notion views ----------
  // <div data-layout-switch="page"> radios; the page's [data-layout-target="page"] gets data-layout="…".
  // The choice is saved in a cookie so the server draws the page in it next time. Pages can listen for
  // "app:layout" (detail: { page, layout }) to redraw themselves.
  document.addEventListener("change", (e) => {
    const r = e.target.closest("[data-layout-switch] input[type=radio]");
    if (!r) return;
    const page = r.closest("[data-layout-switch]").dataset.layoutSwitch;
    document.cookie = "passion_layout_" + page + "=" + encodeURIComponent(r.value) + ";path=/;max-age=31536000;SameSite=Lax";
    document.querySelectorAll("[data-layout-target='" + page + "']").forEach((t) => { t.dataset.layout = r.value; });
    document.dispatchEvent(new CustomEvent("app:layout", { detail: { page, layout: r.value } }));
  });

  // ---------- Archive and Delete (api/archive.php) ----------
  // Buttons: data-archive-row="table:id" / data-delete-row="table:id" / data-restore-row="table:id", with data-name
  // (what to call it) and optional data-note (an extra line for the confirm box). Archive hides it and it can be
  // restored from Manage → Archive; Delete hides it for good (the database keeps it as a record).
  // A page can handle the result itself: listen for "app:removed" on the button and call event.preventDefault().
  App.removeRow = async (btn, mode) => {
    const [table, id] = (btn.dataset[mode + "Row"] || "").split(":");
    const name = btn.dataset.name || "this";
    const note = btn.dataset.note ? " " + btn.dataset.note : "";
    const ask = {
      archive: { title: "Archive " + name + "?", text: "It's hidden everywhere until someone restores it from the Archive page." + note, confirm: "Archive" },
      delete: { title: "Are you sure you want to delete " + name + "?", text: "It's gone for good: it can't be restored from the app. The database keeps it as a record." + note, confirm: "Delete", danger: true },
      restore: null,
    }[mode];
    if (ask && !(await App.confirm(ask))) return;
    try {
      const r = await App.api("api/archive.php", { action: mode, table, id: Number(id) });
      const done = { archive: "Archived", delete: "Deleted", restore: "Restored" }[mode] + " " + (r.name || name) + ".";
      const ev = new CustomEvent("app:removed", { bubbles: true, cancelable: true, detail: { mode, table, id: Number(id), message: done } });
      if (btn.dispatchEvent(ev)) App.reloadWith(done);
    } catch (ex) { App.fail(ex); }
  };
  document.addEventListener("click", (e) => {
    for (const mode of ["archive", "delete", "restore"]) {
      const b = e.target.closest("[data-" + mode + "-row]");
      if (b) { e.preventDefault(); App.removeRow(b, mode); return; }
    }
  });

  // ---------- input checks (the server applies the same rules: includes/actions.php clean_name / clean_email / clean_phone) ----------
  // Mark a field with data-check="name|email|mobile|phone|scholar|address" (and data-label="first name" for messages).
  // Problems show under the field when it loses focus; a form with a bad field won't submit.
  const RULES = {
    name: (v, label) => {
      if (!v) return "Enter the " + label + ".";
      if (/\d/.test(v)) return "The " + label + " can't have numbers.";
      if (!/^[\p{L}\p{M}][\p{L}\p{M} .'’-]*$/u.test(v)) return "Use only letters, spaces, hyphens (-), apostrophes (') and periods (.).";
      if ((v.match(/\p{L}/gu) || []).length < 2) return "The " + label + " needs at least 2 letters.";
      return "";
    },
    email: (v) => (!v ? "Enter the e-mail address." : v.length > 150 || !/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i.test(v) ? "Enter a valid e-mail address, like name@example.com." : ""),
    mobile: (v) => phoneProblem(v, false),
    phone: (v) => phoneProblem(v, true),
    scholar: (v) => (!v ? "Enter the scholar ID, like SCH-2026B-010." : !/^[A-Za-z0-9][A-Za-z0-9-]{2,29}$/.test(v) ? "Use only letters, numbers and dashes, like SCH-2026B-010." : ""),
    address: (v) => (!v ? "Type the house number and street." : v.length < 5 || !/\p{L}/u.test(v) ? "Type the full address: house number, street and barangay." : ""),
  };
  function phoneProblem(v, landline) {
    if (!v) return landline ? "Enter the phone number." : "Enter a mobile number, like 0917 555 0100.";
    if (/[^0-9+\s().-]/.test(v) || (v.includes("+") && v.trim()[0] !== "+")) return "Use only digits, spaces and dashes (and + at the start).";
    let d = v.replace(/\D/g, "");
    if (d.length === 12 && d.startsWith("63")) d = "0" + d.slice(2);
    if (/^09\d{9}$/.test(d)) return "";
    if (landline && /^0[2-8]\d{6,9}$/.test(d)) return "";
    return landline ? "Enter a mobile number (0917 555 0100) or a landline with its area code ((045) 123 4567)." : "Enter a mobile number with 11 digits starting with 09, like 0917 555 0100.";
  }
  /** Problem with one field ("" when fine). Empty optional fields (no required attribute and no data-required) are fine. */
  App.checkField = (el) => {
    const rule = RULES[el.dataset.check];
    if (!rule || el.disabled) return "";
    const v = el.value.trim();
    if (!v && !el.required && el.dataset.required === undefined) return "";
    return rule(v, el.dataset.label || "name");
  };
  function showProblem(el, msg) {
    const field = el.closest(".field") || el.parentElement;
    let note = field.querySelector(":scope > .field-error");
    if (msg && !note) { note = document.createElement("small"); note.className = "field-error"; note.id = (el.id || "f" + Math.random().toString(36).slice(2)) + "-err"; field.appendChild(note); }
    if (note) note.textContent = msg;
    if (msg) { el.setAttribute("aria-invalid", "true"); el.setAttribute("aria-describedby", note.id); }
    else { el.removeAttribute("aria-invalid"); if (note) note.remove(); }
  }
  /** Check every [data-check] field inside root; shows the problems and returns the first one ("" when all fine). */
  App.checkFields = (root) => {
    let first = "";
    let firstEl = null;
    (root || document).querySelectorAll("[data-check]").forEach((el) => {
      if (el.offsetParent === null && el.type !== "hidden") return;   // hidden steps don't count
      const msg = App.checkField(el);
      showProblem(el, msg);
      if (msg && !first) { first = msg; firstEl = el; }
    });
    if (firstEl) firstEl.focus();
    return first;
  };
  document.addEventListener("focusout", (e) => { if (e.target.matches && e.target.matches("[data-check]")) showProblem(e.target, App.checkField(e.target)); });
  document.addEventListener("input", (e) => {
    if (e.target.matches && e.target.matches("[data-check][aria-invalid]") && !App.checkField(e.target)) showProblem(e.target, "");
  });
  // a form with a bad field doesn't submit (runs before the page's own submit handler)
  document.addEventListener("submit", (e) => {
    if (e.target.querySelector("[data-check]") && App.checkFields(e.target)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);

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
    const close = () => { d.close(); setTimeout(() => d.remove(), App.motion ? 170 : 0); };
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

  /** Run fn while btn shows a spinner (and can't be pressed twice). */
  App.busy = async (btn, fn) => {
    App.spin(btn, true);
    try { return await fn(); }
    finally { if (btn && btn.isConnected) App.spin(btn, false); }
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
          document.querySelectorAll("[data-read-all]").forEach((b) => { b.hidden = !r.unread; });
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
      b.hidden = true;
      App.toast("All notifications marked as read.");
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
        empty.innerHTML = "<td colspan='" + (table.tHead ? table.tHead.rows[0].cells.length : 1) + "' class='muted table-empty'></td>";
        table.tBodies[0].appendChild(empty);
      }
      empty.hidden = false;
      empty.cells[0].textContent = rows.length ? "Nothing matches. Clear the search or filters." : (table.dataset.empty || "Nothing here yet.");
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
    if (!tools) {
      if (t.tBodies[0] && !t.tBodies[0].rows.length) applyTable(t);   // an empty table still says so
      return;
    }
    document.querySelectorAll("[data-search='#" + t.id + "']").forEach((i) => i.addEventListener("input", () => { t.dataset.page = 1; applyTable(t); }));
    document.querySelectorAll("[data-filter='#" + t.id + "']").forEach((s) => s.addEventListener("change", () => { t.dataset.page = 1; applyTable(t); }));
    applyTable(t);
  });

  // ---------- CSV export links carry the page's current search and filters ----------
  // <a data-export="users"> reads [data-search='#users'] and the role/state filters; data-export="menu" reads the menu tools.
  document.addEventListener("click", (e) => {
    const a = e.target.closest("a[data-export]");
    if (!a) return;
    const u = new URL(a.href, location.href);
    const val = (sel) => { const el = document.querySelector(sel); return el ? el.value.trim() : ""; };
    const set = (k, v) => { if (v) u.searchParams.set(k, v); else u.searchParams.delete(k); };
    if (a.dataset.export === "users") {
      set("q", val("[data-search='#users']"));
      set("role", val("[data-filter='#users'][data-key='roles']"));
      u.searchParams.set("state", val("[data-filter='#users'][data-key='state']"));
    } else if (a.dataset.export === "menu") {
      set("q", val("[data-menu-search]"));
      set("show", val("[data-menu-show]"));
    }
    a.href = u.toString();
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

  // ---------- unit fields: a faint unit ("hr", "min") right after the number in a box ----------
  // Markup: <span class="unit-field" data-unit="hr"><input class="input" …></span>. Works for boxes added later too.
  const measure = document.createElement("canvas").getContext("2d");
  App.placeUnit = (input) => {
    const wrap = input.closest(".unit-field");
    if (!wrap) return;
    let u = wrap.querySelector(".unit");
    if (!u) { u = document.createElement("span"); u.className = "unit"; u.setAttribute("aria-hidden", "true"); u.textContent = wrap.dataset.unit; wrap.appendChild(u); }
    const cs = getComputedStyle(input);
    measure.font = cs.fontWeight + " " + cs.fontSize + " " + cs.fontFamily;
    const w = measure.measureText(input.value).width;
    u.hidden = input.value === "";
    u.style.left = Math.min(parseFloat(cs.paddingLeft) + parseFloat(cs.borderLeftWidth) + w + 5, input.clientWidth - u.offsetWidth - 4) + "px";
  };
  document.addEventListener("input", (e) => { if (e.target.closest && e.target.closest(".unit-field")) App.placeUnit(e.target); });
  const placeAll = (root) => root.querySelectorAll && root.querySelectorAll(".unit-field > input").forEach(App.placeUnit);
  new MutationObserver((muts) => muts.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType === 1) requestAnimationFrame(() => placeAll(n)); })))
    .observe(document.documentElement, { childList: true, subtree: true });
  document.addEventListener("DOMContentLoaded", () => placeAll(document));

  // ---------- motion: leaving a page, scroll reveal, counting numbers ----------
  if (App.motion) {
    // Browsers without page transitions fade the page out briefly before going to another page of the site.
    const hasPageTransitions = "onpagereveal" in window;
    document.addEventListener("click", (e) => {
      if (hasPageTransitions || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      const a = e.target.closest("a[href]");
      if (!a || a.target || a.hasAttribute("download") || a.dataset.noLeave !== undefined) return;
      const url = new URL(a.href, location.href);
      if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search)) return;   // other sites, and #links on this page
      e.preventDefault();
      document.body.classList.add("is-leaving");
      setTimeout(() => { location.href = url.href; }, 130);
    });
    window.addEventListener("pageshow", () => document.body.classList.remove("is-leaving"));   // coming back with the Back button

    document.addEventListener("DOMContentLoaded", () => {
      // phone menu: links cascade in one after another
      document.querySelectorAll(".sidenav .navlink").forEach((l, i) => l.style.setProperty("--i", Math.min(i, 10)));

      // landing page: sections and cards float up as they scroll into view
      if (document.body.classList.contains("pub") && "IntersectionObserver" in window) {
        const groups = ["[data-reveal]", ".hs:not(.hs-carousel) .hs-head", ".hs .pcard", ".ev-card", ".ev-timeline li", ".ev-banner", ".steps > li", ".steps-intro",
          ".about-text", ".about-photo", ".about-stats > div", ".photo-tile", ".gallery figure", ".hs-reviews blockquote", ".hs-reviews figure", ".visit-text", ".visit-map", ".steps-cta"];
        const io = new IntersectionObserver((entries) => entries.forEach((en) => {
          if (en.isIntersecting) { en.target.classList.add("is-in"); io.unobserve(en.target); }
        }), { rootMargin: "0px 0px -8% 0px", threshold: 0.08 });
        document.querySelectorAll(groups.join(",")).forEach((el) => {
          if (el.getBoundingClientRect().top < window.innerHeight * 0.9) return;   // already on screen: leave it
          const siblings = Array.from(el.parentElement.children);
          el.style.setProperty("--i", Math.min(siblings.indexOf(el), 6));
          el.classList.add("reveal");
          io.observe(el);
        });
      }

      // dashboards: numbers count up to their value (₱12,345.00, 87.4, 28…)
      document.querySelectorAll(".stat-value, .kpi-value").forEach((el) => {
        if (el.children.length > 1) return;
        const m = el.textContent.trim().match(/^([^\d-]*)(-?[\d,]+(?:\.\d+)?)(.*)$/);
        if (!m) return;
        const target = Number(m[2].replace(/,/g, ""));
        if (!isFinite(target) || target === 0) return;
        const decimals = (m[2].split(".")[1] || "").length;
        const commas = m[2].includes(",");
        const fmt = (v) => m[1] + (commas ? v.toLocaleString("en-PH", { minimumFractionDigits: decimals, maximumFractionDigits: decimals }) : v.toFixed(decimals)) + m[3];
        const t0 = performance.now();
        const dur = 700;
        const tick = (now) => {
          const k = Math.min(1, (now - t0) / dur);
          el.textContent = fmt(target * (1 - Math.pow(1 - k, 3)));
          if (k < 1) requestAnimationFrame(tick);
        };
        el.textContent = fmt(0);
        requestAnimationFrame(tick);
      });
    });
  }

  // ---------- flashes ----------
  document.addEventListener("DOMContentLoaded", () => {
    (window.FLASHES || []).forEach((f) => App.toast(f.message, f.type));
    try {
      const f = JSON.parse(sessionStorage.getItem("passion.flash") || "null");
      if (f) { sessionStorage.removeItem("passion.flash"); App.toast(f.message, f.type); }
    } catch (e) { /* ignore */ }
  });
})();
