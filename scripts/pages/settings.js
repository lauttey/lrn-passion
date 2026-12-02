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
      const social = [...form.querySelectorAll("[data-social-row]")].map((r) => ({
        platform: r.querySelector("[data-s-platform]").value, label: r.querySelector("[data-s-label]").value.trim(), url: r.querySelector("[data-s-url]").value.trim(),
      }));
      try { await App.api("api/settings.php", Object.assign({ action: "save" }, App.formData(form), { social_links: social })); App.reloadWith("Settings saved."); }
      catch (ex) { err.textContent = ex.message; }
    });
  });
  // social links: any number of optional links; "Other" asks for a name
  const socialRows = form.querySelector("[data-social-rows]");
  if (socialRows) {
    form.querySelector("[data-social-add]").addEventListener("click", () => {
      socialRows.appendChild(form.querySelector("[data-social-template]").content.firstElementChild.cloneNode(true));
      const row = socialRows.lastElementChild;
      row.querySelector("[data-s-platform]").value = "facebook";
      row.querySelector("[data-s-platform]").focus();
      form.classList.add("is-dirty");
    });
    socialRows.addEventListener("change", (e) => {
      const sel = e.target.closest("[data-s-platform]");
      if (sel) { const lab = sel.closest("[data-social-row]").querySelector("[data-s-label]"); lab.hidden = sel.value !== "other"; if (!lab.hidden) lab.focus(); }
    });
    socialRows.addEventListener("click", async (e) => {
      const x = e.target.closest("[data-s-x]");
      if (!x) return;
      const row = x.closest("[data-social-row]");
      const sel = row.querySelector("[data-s-platform]");
      const name = sel.value === "other" ? row.querySelector("[data-s-label]").value.trim() || "this link" : "the " + sel.selectedOptions[0].textContent + " link";
      if (!(await App.confirm({ title: "Are you sure you want to delete " + name + "?", text: "It leaves the footer when you save the settings.", confirm: "Delete link", danger: true }))) return;
      row.remove();
      form.classList.add("is-dirty");
    });
  }

  const reset = form.querySelector("[data-reset-demo]");
  if (reset) reset.addEventListener("click", async () => {
    if (!(await App.confirm({ title: "Reset the demo data?", text: "Orders, stock, schedule, users and home page changes made in the demo are replaced by the original demo data. You stay signed in if your account is in the demo data.", confirm: "Reset demo data", danger: true }))) return;
    try { await App.api("api/settings.php", { action: "reset_demo" }); form.classList.remove("is-dirty"); App.reloadWith("Demo data reset."); }
    catch (ex) { App.fail(ex); }
  });
  // ---------- opening calendar ----------
  // Shows each date as open, a usual day off, closed all day, a half day, or open on a usual day off. Clicking a
  // date (today or later) opens a dialog to pick the kind of day, its hours and the reason; it saves right away
  // (api/settings.php, special_day). Every change adds a new row (the old one is archived). The weekday boxes
  // above change what "usual" means as soon as they are ticked, and are saved with the form.
  const C = (window.PAGE || {}).calendar;
  const cal = document.querySelector("[data-cal]");
  if (C && cal) {
    let special = C.special || {};
    const REASONS = C.reasons || {};
    const grid = cal.querySelector("[data-cal-grid]");
    const title = cal.querySelector("[data-cal-title]");
    const iso = (d) => d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
    const t = new Date(C.today + "T00:00:00");
    let month = new Date(t.getFullYear(), t.getMonth(), 1);
    const weekdays = () => Array.from(form.querySelectorAll("[data-weekday]:checked")).map((b) => Number(b.value));
    const isoDay = (d) => (d.getDay() + 6) % 7 + 1;
    const nice = (key) => new Date(key + "T00:00:00").toLocaleDateString("en-PH", { weekday: "short", month: "short", day: "numeric", year: "numeric" });
    const hm = (v) => { if (!v) return ""; const [h, m] = v.split(":").map(Number); return ((h + 11) % 12 + 1) + (m ? ":" + String(m).padStart(2, "0") : "") + (h < 12 ? " AM" : " PM"); };
    const usualOpen = (d) => weekdays().includes(isoDay(d));
    const stateOf = (key, d) => {
      const sp = special[key];
      if (sp) return { CLOSED: "closed", HALF_DAY: "half", OPEN: "extra" }[sp.type] || "closed";
      return usualOpen(d) ? "open" : "off";
    };
    const why = (sp) => (sp && (sp.note || sp.reason_label)) || "";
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
        const label = { open: "", off: "Day off", closed: why(sp) || "Closed", half: sp ? hm(sp.from) + "–" + hm(sp.to) : "", extra: why(sp) || "Open" }[st];
        const said = { open: "open", off: "usual day off", closed: "closed all day", half: sp ? "half day, open " + hm(sp.from) + " to " + hm(sp.to) : "", extra: "open on a usual day off" }[st] + (why(sp) ? ", " + why(sp) : "");
        h += "<button type='button' class='cal-day is-" + st + (past ? " is-past" : "") + (key === C.today ? " is-today" : "") + "' data-day='" + key + "'" + (past ? " disabled" : "") +
          " aria-label='" + App.esc(nice(key) + ": " + said) + "'>" +
          "<span class='cal-n'>" + n + "</span>" + (label ? "<span class='cal-l'>" + App.esc(label) + "</span>" : "") +
          (st === "half" && why(sp) ? "<span class='cal-l cal-why'>" + App.esc(why(sp)) + "</span>" : "") + "</button>";
      }
      grid.innerHTML = h;
    }
    function dayDialog(key) {
      const d = new Date(key + "T00:00:00");
      const sp = special[key] || null;
      const onDay = usualOpen(d);
      // the kinds of day that make sense for this date
      const kinds = onDay
        ? [["USUAL", "Open as usual", hm(C.open) + " – " + hm(C.close)], ["HALF_DAY", "Half day", "Shorter hours"], ["CLOSED", "Closed all day", "Orders wait for the next open day"]]
        : [["USUAL", "Day off as usual", "Closed"], ["OPEN", "Open this day", "Pick the hours"]];
      const cur = sp ? sp.type : "USUAL";
      const from = sp && sp.from ? sp.from : (cur === "HALF_DAY" ? C.open : C.open);
      const to = sp && sp.to ? sp.to : (onDay ? "12:00" : C.close);
      const body =
        "<fieldset class='daykinds' role='radiogroup' aria-label='Kind of day'>" + kinds.map(([v, l, sub]) =>
          "<label class='daykind'><input type='radio' name='daykind' value='" + v + "'" + (v === cur ? " checked" : "") + "><span><strong>" + App.esc(l) + "</strong><small>" + App.esc(sub) + "</small></span></label>").join("") + "</fieldset>" +
        "<div class='daymore' data-more>" +
          "<div class='form-grid cols-2' data-times><div class='field'><label for='cal-from'>Opens</label><input class='input' type='time' id='cal-from' value='" + App.esc(from) + "'></div>" +
          "<div class='field'><label for='cal-to'>Closes</label><input class='input' type='time' id='cal-to' value='" + App.esc(to) + "'></div></div>" +
          "<div class='field'><span class='label' id='cal-reason-l'>Reason</span><div class='reason-picks' role='radiogroup' aria-labelledby='cal-reason-l'>" +
            Object.entries(REASONS).map(([k, l]) => "<label class='reason-pick'><input type='radio' name='reason' value='" + k + "'" + (sp && sp.reason === k ? " checked" : "") + "><span>" + App.esc(l) + "</span></label>").join("") + "</div></div>" +
          "<div class='field'><label for='cal-note'>Note for customers <span class='faint'>(optional)</span></label>" +
          "<input class='input' id='cal-note' maxlength='100' placeholder='e.g. Birthday booking in the afternoon' value='" + App.esc((sp && sp.note) || "") + "'></div>" +
        "</div><p class='form-error'></p>";
      const dlg = App.dialog({ title: nice(key), body, autofocus: false,
        actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='button' class='btn btn-primary' data-save>Save</button>"] });
      const q = (sel) => dlg.body.querySelector(sel);
      const kind = () => (q("input[name=daykind]:checked") || {}).value || "USUAL";
      const sync = () => {
        const k = kind();
        q("[data-more]").hidden = k === "USUAL";
        q("[data-times]").hidden = !(k === "HALF_DAY" || k === "OPEN");
      };
      dlg.body.querySelectorAll("input[name=daykind]").forEach((r) => r.addEventListener("change", sync));
      sync();
      dlg.foot.querySelector("[data-x]").onclick = dlg.close;
      const save = dlg.foot.querySelector("[data-save]");
      save.addEventListener("click", () => App.busy(save, async () => {
        const k = kind();
        try {
          const r = await App.api("api/settings.php", { action: "special_day", date: key, type: k, open_time: q("#cal-from").value, close_time: q("#cal-to").value,
            reason: (q("input[name=reason]:checked") || {}).value || "", note: q("#cal-note").value });
          special = r.special || {};
          render();
          dlg.close();
          App.toast({ USUAL: "Back to the usual for ", CLOSED: "Closed all day on ", HALF_DAY: "Half day on ", OPEN: "Open on " }[k] + nice(key) + ".");
        } catch (e) { q(".form-error").textContent = e.message; }
      }));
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
