/* Admin settings: save the whole form at once. */
(function () {
  "use strict";
  const form = document.getElementById("settings-form");
  if (!form) return;
  const err = form.querySelector("[data-error]");
  form.addEventListener("input", () => form.classList.add("is-dirty"));
  form.addEventListener("reset", () => { form.classList.remove("is-dirty"); err.textContent = ""; });
  form.addEventListener("submit", (e) => {
    e.preventDefault();
    err.textContent = "";
    App.busy(form.querySelector("[type=submit]"), async () => {
      try { await App.api("api/settings.php", Object.assign({ action: "save" }, App.formData(form))); App.reloadWith("Settings saved."); }
      catch (ex) { err.textContent = ex.message; }
    });
  });
  const reset = form.querySelector("[data-reset-demo]");
  if (reset) reset.addEventListener("click", async () => {
    if (!(await App.confirm({ title: "Reset the demo data?", text: "Orders, stock, schedule, users and home page changes made in the demo are replaced by the original demo data. You stay signed in if your account is in the demo data.", confirm: "Reset demo data", danger: true }))) return;
    try { await App.api("api/settings.php", { action: "reset_demo" }); form.classList.remove("is-dirty"); App.reloadWith("Demo data reset."); }
    catch (ex) { App.fail(ex); }
  });
  // ---------- opening calendar ----------
  // Shows each date as open, a usual day off, closed on that date, or open on a usual day off. Clicking a date
  // (today or later) closes or opens it right away (api/settings.php, special_day); the weekday boxes above
  // change what "usual" means as soon as they are ticked, and are saved with the form.
  const C = (window.PAGE || {}).calendar;
  const cal = document.querySelector("[data-cal]");
  if (C && cal) {
    let special = C.special || {};
    const grid = cal.querySelector("[data-cal-grid]");
    const title = cal.querySelector("[data-cal-title]");
    const iso = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
    const t = new Date(C.today + "T00:00:00");
    let month = new Date(t.getFullYear(), t.getMonth(), 1);
    const weekdays = () => Array.from(form.querySelectorAll("[data-weekday]:checked")).map((b) => Number(b.value));
    const isoDay = (d) => (d.getDay() + 6) % 7 + 1;
    const nice = (key) => new Date(key + "T00:00:00").toLocaleDateString("en-PH", { weekday: "short", month: "short", day: "numeric", year: "numeric" });
    const stateOf = (key, d) => {
      const sp = special[key];
      if (sp) return sp.open ? "extra" : "closed";
      return weekdays().includes(isoDay(d)) ? "open" : "off";
    };
    function render() {
      title.textContent = month.toLocaleDateString("en-PH", { month: "long", year: "numeric" });
      let h = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"].map((w) => "<span class='cal-dow' role='columnheader'>" + w + "</span>").join("");
      const lead = isoDay(month) - 1;
      for (let i = 0; i < lead; i++) h += "<span class='cal-blank'></span>";
      const days = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
      for (let n = 1; n <= days; n++) {
        const d = new Date(month.getFullYear(), month.getMonth(), n);
        const key = iso(d);
        const st = stateOf(key, d);
        const past = key < C.today;
        const sp = special[key];
        const label = { open: "", off: "Day off", closed: (sp && sp.note) || "Closed", extra: "Open" }[st];
        h += "<button type='button' class='cal-day is-" + st + (past ? " is-past" : "") + (key === C.today ? " is-today" : "") + "' data-day='" + key + "'" + (past ? " disabled" : "") +
          " aria-label='" + App.esc(nice(key) + ": " + ({ open: "open", off: "usual day off", closed: "closed" + (sp && sp.note ? ", " + sp.note : ""), extra: "open on a usual day off" }[st])) + "'>" +
          "<span class='cal-n'>" + n + "</span>" + (label ? "<span class='cal-l'>" + App.esc(label) + "</span>" : "") + "</button>";
      }
      grid.innerHTML = h;
    }
    async function setDay(key, state, note) {
      const r = await App.api("api/settings.php", { action: "special_day", date: key, state, note: note || "" });
      special = r.special || {};
      render();
    }
    function dayDialog(key) {
      const d = new Date(key + "T00:00:00");
      const st = stateOf(key, d);
      const sp = special[key] || {};
      const noteField = (placeholder, value) => "<div class='field' style='margin-top:12px'><label for='cal-note'>Note for customers <span class='faint'>(optional)</span></label>" +
        "<input class='input' id='cal-note' maxlength='100' placeholder='" + App.esc(placeholder) + "' value='" + App.esc(value || "") + "'></div>";
      const conf = {
        open: { title: "Close on " + nice(key) + "?", text: "Customers can still order ahead; those orders are prepared on the next open day.", body: noteField("e.g. Christmas Day, Company outing"),
          actions: [["closed", "Close that day", "btn-danger"]] },
        off: { title: "Open on " + nice(key) + "?", text: "It's usually a day off. The café opens with the usual hours (" + C.open + " – " + C.close + ").", body: noteField("e.g. Open for the family day"),
          actions: [["open", "Open that day", "btn-primary"]] },
        closed: { title: nice(key) + " is closed", text: sp.note ? "Customers see: " + sp.note : "Customers see that the café is closed that day.", body: noteField("e.g. Christmas Day", sp.note),
          actions: [["closed", "Save the note", ""], ["usual", "Open as usual", "btn-primary"]] },
        extra: { title: nice(key) + " is open", text: "It's usually a day off; the café opens that day with the usual hours.", body: noteField("e.g. Open for the family day", sp.note),
          actions: [["open", "Save the note", ""], ["usual", "Back to a day off", "btn-danger"]] },
      }[st];
      const dlg = App.dialog({ title: conf.title, body: "<p class='muted'>" + App.esc(conf.text) + "</p>" + conf.body + "<p class='form-error'></p>", autofocus: false,
        actions: ["<button type='button' class='btn' data-x>Cancel</button>"].concat(conf.actions.map(([state, label, cls]) => "<button type='button' class='btn " + cls + "' data-set='" + state + "'>" + App.esc(label) + "</button>")) });
      dlg.foot.querySelector("[data-x]").onclick = dlg.close;
      dlg.foot.querySelectorAll("[data-set]").forEach((b) => b.addEventListener("click", () => App.busy(b, async () => {
        try {
          await setDay(key, b.dataset.set, dlg.body.querySelector("#cal-note").value);
          dlg.close();
          App.toast({ closed: "Closed on ", open: "Open on ", usual: "Back to the usual for " }[b.dataset.set] + nice(key) + ".");
        } catch (e) { dlg.body.querySelector(".form-error").textContent = e.message; }
      })));
    }
    grid.addEventListener("click", (e) => { const b = e.target.closest("[data-day]"); if (b && !b.disabled) dayDialog(b.dataset.day); });
    cal.querySelector("[data-cal-prev]").onclick = () => { month = new Date(month.getFullYear(), month.getMonth() - 1, 1); render(); };
    cal.querySelector("[data-cal-next]").onclick = () => { month = new Date(month.getFullYear(), month.getMonth() + 1, 1); render(); };
    form.querySelectorAll("[data-weekday]").forEach((b) => b.addEventListener("change", render));
    render();
  }

  window.addEventListener("beforeunload", (e) => { if (form.classList.contains("is-dirty")) { e.preventDefault(); e.returnValue = ""; } });
  form.addEventListener("submit", () => form.classList.remove("is-dirty"), true);
})();
