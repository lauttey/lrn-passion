/* ==========================================================================
   Staff order board: filters, moving orders along, cancelling, and a light refresh
   whenever something changes. The order pop-up is scripts/order-popup.js.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const wrap = document.querySelector("[data-board-wrap]");
  const Pop = window.OrderPopup;
  if (!wrap || !Pop) return;
  let version = P.version;
  let busy = false;

  const getJSON = async (params) => {
    let res;
    try { res = await fetch(P.self + "?" + params, { credentials: "same-origin", headers: { Accept: "application/json" } }); }
    catch (e) { throw new Error("Can't reach the server. Check that XAMPP's Apache is running."); }
    const data = await res.json().catch(() => null);
    if (!data || !data.ok) throw new Error((data && data.error) || "Your session ended. Sign in again.");
    return data;
  };

  // ---------- filters ----------
  const search = document.querySelector("[data-board-search]");
  const typeOf = () => { const r = document.querySelector("input[name=board-type]:checked"); return r ? r.value : ""; };
  function applyFilters() {
    const t = typeOf();
    const q = (search ? search.value : "").trim().toLowerCase();
    wrap.querySelectorAll(".bcol").forEach((col) => {
      let shown = 0;
      col.querySelectorAll(".tcard").forEach((c) => {
        const ok = (!t || c.dataset.type === t) && (!q || c.dataset.search.includes(q));
        c.hidden = !ok;
        if (ok) shown++;
      });
      col.querySelector(".bcol-head .n").textContent = shown;
      const sw = document.querySelector("[data-col-count='" + col.dataset.col + "']");
      if (sw) sw.textContent = shown;
      let none = col.querySelector(".bcol-none");
      const total = col.querySelectorAll(".tcard").length;
      if (total && !shown) {
        if (!none) { none = document.createElement("p"); none.className = "bcol-empty bcol-none"; none.textContent = "Nothing here matches."; col.querySelector(".bcards").appendChild(none); }
        none.hidden = false;
      } else if (none) none.hidden = true;
    });
  }
  document.querySelectorAll("input[name=board-type]").forEach((r) => r.addEventListener("change", applyFilters));
  if (search) search.addEventListener("input", applyFilters);
  document.querySelectorAll("input[name=board-col]").forEach((r) => r.addEventListener("change", () => { wrap.dataset.show = r.value; }));

  // ---------- refresh ----------
  const subtitle = document.querySelector(".topbar-sub");
  const updated = document.querySelector("[data-updated]");
  const live = document.querySelector("[data-live]");
  const placedIds = () => (wrap.querySelector("[data-board]").dataset.placedIds || "").split(",").filter(Boolean);
  let knownPlaced = new Set(placedIds().map((s) => s.split(":")[0]));

  async function refreshBoard(quiet) {
    try {
      const d = await getJSON("partial=board");
      const scrollers = Array.from(wrap.querySelectorAll(".bcards")).map((c) => c.scrollTop);
      const focused = document.activeElement && document.activeElement.closest(".tcard") ? document.activeElement.closest(".tcard").dataset.open : null;
      wrap.innerHTML = d.html;
      wrap.querySelectorAll(".bcards").forEach((c, i) => { c.scrollTop = scrollers[i] || 0; });
      if (focused) { const f = wrap.querySelector(".tcard[data-open='" + focused + "']"); if (f) f.focus({ preventScroll: true }); }
      version = d.version;
      markOpen(Pop.id());
      applyFilters();
      const ids = placedIds();
      if (!quiet) {
        const fresh = [];
        ids.forEach((s) => {
          const [id, number, type] = s.split(":");
          if (!knownPlaced.has(id)) { App.toast("New order " + number + " · " + type); fresh.push({ id, number, type }); }
        });
        if (fresh.length) signal(fresh);
      }
      knownPlaced = new Set(ids.map((s) => s.split(":")[0]));
      const nav = document.querySelector(".navlink[href*='staff/orders'] .navcount");
      if (nav) { nav.textContent = d.placed; nav.hidden = !d.placed; }
      const counts = ["PLACED", "PREPARING", "READY"].map((k) => wrap.querySelectorAll("[data-col='" + k + "'] .tcard").length);
      if (subtitle && live) {
        subtitle.innerHTML = "";
        subtitle.appendChild(live);
        subtitle.insertAdjacentText("beforeend", " · " + counts[0] + " new, " + counts[1] + " preparing, " + counts[2] + " ready");
      }
      if (updated) updated.textContent = "Updated " + new Date().toLocaleTimeString("en-PH", { hour: "numeric", minute: "2-digit" });
      if (live) live.classList.remove("is-off");
    } catch (e) {
      if (live) live.classList.add("is-off");
      if (!quiet) App.fail(e);
    }
  }

  // ---------- new-order signal: a chime, a flashing tab title, a desktop notification, a glowing ticket ----------
  const SOUND_KEY = "passion.board.sound";
  let soundOn = true;
  try { soundOn = localStorage.getItem(SOUND_KEY) !== "0"; } catch (e) { /* storage off */ }
  const soundBtn = document.querySelector("[data-sound-toggle]");
  const syncSoundBtn = () => {
    if (!soundBtn) return;
    soundBtn.setAttribute("aria-pressed", soundOn ? "true" : "false");
    soundBtn.classList.toggle("is-off", !soundOn);
    soundBtn.querySelector("span").textContent = soundOn ? "Sound on" : "Sound off";
  };
  let audio = null;
  const chime = () => {
    if (!soundOn) return;
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      if (audio.state === "suspended") audio.resume();
      [[880, 0], [1175, 0.16], [1568, 0.32]].forEach(([f, t]) => {
        const o = audio.createOscillator(), g = audio.createGain();
        o.type = "sine"; o.frequency.value = f;
        g.gain.setValueAtTime(0.0001, audio.currentTime + t);
        g.gain.exponentialRampToValueAtTime(0.35, audio.currentTime + t + 0.02);
        g.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + t + 0.45);
        o.connect(g).connect(audio.destination);
        o.start(audio.currentTime + t); o.stop(audio.currentTime + t + 0.5);
      });
    } catch (e) { /* no sound on this browser */ }
  };
  if (soundBtn) soundBtn.addEventListener("click", () => {
    soundOn = !soundOn;
    try { localStorage.setItem(SOUND_KEY, soundOn ? "1" : "0"); } catch (e) { /* storage off */ }
    syncSoundBtn();
    if (soundOn) {
      chime();   // a click unlocks sound in the browser, and lets staff hear it
      if (window.Notification && Notification.permission === "default") Notification.requestPermission();
    }
  });
  syncSoundBtn();
  // browsers only play sound after the page was clicked once: unlock it on the first click anywhere
  document.addEventListener("pointerdown", () => { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) { /* none */ } }, { once: true });
  const baseTitle = document.title;
  let flashTimer = null, unseen = 0;
  const flashTitle = (n) => {
    unseen += n;
    clearInterval(flashTimer);
    let on = false;
    flashTimer = setInterval(() => { on = !on; document.title = on ? "(" + unseen + ") New order!" : baseTitle; }, 1000);
  };
  const stopFlash = () => { clearInterval(flashTimer); flashTimer = null; unseen = 0; document.title = baseTitle; };
  window.addEventListener("focus", stopFlash);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) setTimeout(stopFlash, 1500); });
  function signal(fresh) {
    chime();
    if (document.hidden || !document.hasFocus()) flashTitle(fresh.length);
    if (soundOn && window.Notification && Notification.permission === "granted" && document.hidden) {
      try { new Notification("New order " + fresh[0].number, { body: fresh.length > 1 ? fresh.length + " new orders are waiting." : fresh[0].type + " · open the board to start it.", tag: "passion-new-order" }); } catch (e) { /* not allowed */ }
    }
    fresh.forEach((f) => { const c = wrap.querySelector(".tcard[data-open='" + f.id + "']"); if (c) c.classList.add("is-new"); });
  }

  // ---------- layouts (Board / List / Table / Tiles): the server draws the chosen one ----------
  document.addEventListener("app:layout", async (e) => {
    if (e.detail.page !== "staff-orders") return;
    wrap.classList.add("is-loading");
    try { await refreshBoard(true); } finally { wrap.classList.remove("is-loading"); }
  });
  // the waiting time on each ticket keeps counting: redraw quietly every minute
  setInterval(() => { if (!busy && !document.hidden) refreshBoard(true); }, 60000);

  let timer = null;
  async function poll() {
    clearTimeout(timer);
    if (!busy) {
      try {
        const r = await App.api("api/queue.php", { action: "version" });
        if (r.version !== version) {
          await refreshBoard(false);
          Pop.refresh();
        }
        if (live) live.classList.remove("is-off");
      } catch (e) { if (live) live.classList.add("is-off"); }
    }
    timer = setTimeout(poll, document.hidden ? 20000 : 6000);
  }
  document.addEventListener("visibilitychange", () => { if (!document.hidden) poll(); });
  timer = setTimeout(poll, 6000);

  // ---------- pop-up ----------
  const markOpen = (id) => wrap.querySelectorAll(".tcard").forEach((c) => c.classList.toggle("is-open", Number(c.dataset.open) === Number(id)));
  Pop.onChange(markOpen);
  // reading a chat clears the count on the ticket
  document.addEventListener("chat:closed", () => refreshBoard(true));

  // ---------- actions ----------
  /**
   * Moves an order one step along. src is the button in the pop-up ([data-advance]) or, when the
   * ticket was dragged, the ticket itself (data-open, data-number, data-step, data-collect).
   */
  /** "Who's taking it?" when a delivery goes out. Resolves to a staff id, or null when cancelled. */
  function pickRunner(number) {
    return new Promise((resolve) => {
      const list = P.runners || [];
      const first = (list.find((r) => r.rank === 0) || list.find((r) => r.id === P.me) || list[0] || {}).id;
      const dlg = App.dialog({
        title: "Who's taking " + number + "?",
        body: "<p class='muted'>The customer sees who is bringing their order.</p><div class='runner-picks' role='radiogroup' aria-label='Runner'>" +
          list.map((r) => "<label class='choice runner-pick'><input type='radio' name='runner' value='" + r.id + "'" + (r.id === first ? " checked" : "") + ">" +
            "<span class='choice-body'><span class='choice-title'>" + App.esc(r.name) + (r.id === P.me ? " (you)" : "") + "</span>" +
            (r.note ? "<span class='choice-sub'>" + App.esc(r.note) + "</span>" : "") + "</span></label>").join("") + "</div>",
        autofocus: false,
        actions: ["<button type='button' class='btn' data-x>Go back</button>", "<button type='submit' class='btn btn-primary'>" + App.icon("truck") + "Send out</button>"],
      });
      let done = false;
      const finish = (v) => { if (!done) { done = true; dlg.close(); resolve(v); } };
      dlg.foot.querySelector("[data-x]").onclick = () => finish(null);
      dlg.dialog.querySelector("[data-close]").onclick = () => finish(null);
      dlg.dialog.addEventListener("close", () => finish(null));
      dlg.form.onsubmit = (e) => { e.preventDefault(); const r = dlg.form.querySelector("[name=runner]:checked"); finish(r ? Number(r.value) : null); };
      const checked = dlg.form.querySelector("[name=runner]:checked");
      if (checked) checked.focus();
    });
  }

  async function advance(src, dropCol) {
    const id = Number(src.dataset.advance || src.dataset.open);
    const step = src.dataset.step;
    let runner = null;
    if (src.dataset.runner === "1") {
      runner = await pickRunner(src.dataset.number);
      if (!runner) return;
    }
    if (src.dataset.collect) {
      const ok = await App.confirm({ title: "Collect " + src.dataset.collect + " first", text: src.dataset.number + " is paid in cash. Take the " + src.dataset.collect + " before you mark it " + step.toLowerCase() + ".", confirm: "Cash collected · " + step });
      if (!ok) return;
    }
    busy = true;
    const run = async () => {
      try {
        const r = await App.api("api/queue.php", { action: "advance", order_id: id, runner_id: runner });
        const who = runner ? (P.runners.find((x) => x.id === runner) || {}).name : null;
        const mail = (r && r.receipt_email) || {};
        App.toast(src.dataset.number + ": " + step.toLowerCase() + (who ? " with " + who.split(" ")[0] : "") + "." + (mail.sent ? " Receipt e-mailed to " + mail.to + "." : ""));
        if (mail.failed) App.toast("The receipt e-mail to " + mail.to + " didn't go through. The order is still complete. " + mail.why, "error");
      } catch (e) { App.fail(e); }
      await refreshBoard(true);
      if (Pop.id() === id) Pop.refresh();
    };
    if (dropCol) {
      // show the ticket in its new column straight away; the refresh redraws it properly
      const cards = dropCol.querySelector(".bcards");
      const empty = cards.querySelector(".bcol-empty:not(.bcol-none)");
      if (empty) empty.remove();
      src.classList.add("is-moving");
      src.removeAttribute("draggable");
      cards.appendChild(src);
      await run();
    } else {
      await App.busy(src, run);
    }
    busy = false;
  }

  // ---------- drag a ticket onto the next column ----------
  // Only the next stage accepts the drop (Order placed → Preparing → Ready → Done); it lights up while dragging.
  let dragged = null;
  const target = () => dragged && wrap.querySelector(".bcol[data-col='" + dragged.dataset.next + "']");
  const hintText = (card) => "Drop here: " + card.dataset.step;
  function endDrag() {
    wrap.querySelectorAll(".bcol").forEach((c) => c.classList.remove("is-drop-target", "is-drop-over", "is-drop-blocked"));
    wrap.querySelectorAll(".bdrop-hint").forEach((h) => h.remove());
    if (dragged) dragged.classList.remove("is-dragging");
    wrap.classList.remove("is-dragging");
    dragged = null;
    busy = false;
  }
  wrap.addEventListener("dragstart", (e) => {
    const card = e.target.closest && e.target.closest(".tcard[draggable=true]");
    if (!card) return;
    dragged = card;
    busy = true;                                    // no refresh while a ticket is in the air
    e.dataTransfer.effectAllowed = "move";
    e.dataTransfer.setData("text/plain", card.dataset.open);
    const t = target();
    wrap.classList.add("is-dragging");
    wrap.querySelectorAll(".bcol").forEach((c) => c.classList.add(c === t ? "is-drop-target" : "is-drop-blocked"));
    card.closest(".bcol").classList.remove("is-drop-blocked");
    if (t) {
      const hint = document.createElement("div");
      hint.className = "bdrop-hint";
      hint.innerHTML = App.icon("arrow-right") + "<span>" + App.esc(hintText(card)) + "</span>";
      t.querySelector(".bcards").prepend(hint);
      t.querySelector(".bcards").scrollTop = 0;
    }
    requestAnimationFrame(() => card.classList.add("is-dragging"));
  });
  wrap.addEventListener("dragover", (e) => {
    const t = target();
    if (!t) return;
    const over = e.target.closest && e.target.closest(".bcol");
    t.classList.toggle("is-drop-over", over === t);
    if (over === t) { e.preventDefault(); e.dataTransfer.dropEffect = "move"; }
  });
  wrap.addEventListener("dragleave", (e) => {
    const t = target();
    if (t && !t.contains(e.relatedTarget)) t.classList.remove("is-drop-over");
  });
  wrap.addEventListener("drop", (e) => {
    const t = target();
    const over = e.target.closest && e.target.closest(".bcol");
    if (!t || over !== t) return;
    e.preventDefault();
    const card = dragged;
    endDrag();
    busy = true;
    advance(card, t);
  });
  wrap.addEventListener("dragend", () => { if (dragged) endDrag(); });

  async function cancel(btn) {
    const paid = btn.dataset.paid === "1";
    const reason = await App.confirm({
      title: "Cancel " + btn.dataset.number + "?",
      text: "The pieces go back to stock" + (paid ? " and the payment is marked for refund" : "") + ". The customer sees your reason.",
      confirm: "Cancel order", danger: true, input: true, inputRequired: true, inputLabel: "Reason", inputPlaceholder: "e.g. Out of croissants, customer asked to cancel",
    });
    if (reason === null) return;
    busy = true;
    try {
      await App.api("api/queue.php", { action: "cancel", order_id: Number(btn.dataset.cancel), reason });
      App.toast(btn.dataset.number + " was cancelled.");
      await refreshBoard(true);
      Pop.refresh();
    } catch (e) { App.fail(e); }
    busy = false;
  }

  document.addEventListener("click", (e) => {
    const adv = e.target.closest("[data-advance]");
    if (adv) { e.preventDefault(); e.stopPropagation(); advance(adv); return; }
    const can = e.target.closest("[data-cancel]");
    if (can) { e.preventDefault(); cancel(can); }
  });

  applyFilters();
})();
