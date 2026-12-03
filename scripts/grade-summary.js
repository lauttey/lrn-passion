/* ==========================================================================
   Grade summary pop-up: one person's grades (all time, by month or a date
   range, by station and shift). Admins open anyone's from Schedule & grades
   and can change grades; staff open their own from the Schedule page (read only).
   GradeSummary.open(staffId, { name, stations, shifts, edit(grade, firstName, done) })
   ========================================================================== */
(function () {
  "use strict";
  const dayName = (iso) => new Date(iso + "T00:00:00").toLocaleDateString("en-PH", { weekday: "short", month: "short", day: "numeric" });
  const tone = (g) => (g >= 90 ? "ok" : g >= 80 ? "info" : g >= 70 ? "warn" : "bad");
  const fmt1 = (n) => (n === null || n === undefined ? "–" : (Math.round(n * 10) / 10).toString());
  const monthNow = () => { const d = new Date(); return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0"); };
  const shiftMonth = (ym, by) => { const [y, m] = ym.split("-").map(Number); const d = new Date(y, m - 1 + by, 1); return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0"); };
  const monthLabel = (ym) => new Date(ym + "-01T00:00:00").toLocaleDateString("en-PH", { month: "long", year: "numeric" });
  const longDate = (iso) => new Date(iso + "T00:00:00").toLocaleDateString("en-PH", { weekday: "short", month: "short", day: "numeric", year: "numeric" });

  function open(staffId, o) {
    o = o || {};
    const f = { period: "all", month: monthNow(), from: "", to: "", station_id: "", shift_id: "" };
    let months = [];
    let showAll = false;
    let seq = 0;
    let changed = false; // a grade was changed here: the week grid behind is out of date

    const dlg = App.dialog({
      title: "Grade summary · " + (o.name || "Staff"), wide: true, className: "dialog-summary", autofocus: false,
      body: "<div class='gs-filters' role='group' aria-label='Filter the grades'>" +
        "<div class='segmented' role='radiogroup' aria-label='Period'>" +
        [["all", "All time"], ["month", "By month"], ["range", "Date range"]].map(([v, t]) => "<label><input type='radio' name='gs_period' value='" + v + "'" + (v === "all" ? " checked" : "") + "><span>" + t + "</span></label>").join("") +
        "</div>" +
        "<div class='gs-month' data-show='month' hidden><button type='button' class='icon-btn' data-month-step='-1' aria-label='Previous month'>" + App.icon("chevron-left") + "</button>" +
        "<select class='select' name='gs_month' aria-label='Month'></select>" +
        "<button type='button' class='icon-btn' data-month-step='1' aria-label='Next month'><span style='display:inline-flex;transform:rotate(180deg)'>" + App.icon("chevron-left") + "</span></button></div>" +
        "<div class='gs-range' data-show='range' hidden><input class='input' type='date' name='gs_from' aria-label='From'><span class='faint'>to</span><input class='input' type='date' name='gs_to' aria-label='To'></div>" +
        "<select class='select' name='gs_station' aria-label='Station'><option value=''>All stations</option>" + (o.stations || []).map((s) => "<option value='" + s.id + "'>" + App.esc(s.name) + "</option>").join("") + "</select>" +
        "<select class='select' name='gs_shift' aria-label='Shift'><option value=''>All shifts</option>" + (o.shifts || []).map((s) => "<option value='" + s.id + "'>" + App.esc(s.name) + "</option>").join("") + "</select>" +
        "<button type='button' class='btn btn-sm btn-ghost' data-reset hidden>Clear filters</button>" +
        "</div><div class='gs-out' aria-live='polite'><p class='muted' style='padding:30px 0;text-align:center'>Loading grades…</p></div>",
    });
    dlg.form.onsubmit = (e) => e.preventDefault(); // Enter in a date box must not close the pop-up
    // closing after a change reloads the page so the week grid shows the new grades
    const closeSummary = () => { dlg.close(); if (changed) App.reloadWith("Grades updated."); };
    dlg.dialog.querySelector("[data-close]").onclick = closeSummary;
    dlg.dialog.addEventListener("cancel", (e) => { e.preventDefault(); e.stopImmediatePropagation(); closeSummary(); });
    const body = dlg.body;
    const out = body.querySelector(".gs-out");
    const $ = (sel) => body.querySelector(sel);

    function syncControls() {
      body.querySelectorAll("[data-show]").forEach((el) => { el.hidden = el.dataset.show !== f.period; });
      const list = months.slice();
      if (!list.some((m) => m.value === f.month)) list.push({ value: f.month, label: monthLabel(f.month) });
      list.sort((a, b) => (a.value < b.value ? 1 : -1));
      $("[name=gs_month]").innerHTML = list.map((m) => "<option value='" + m.value + "'" + (m.value === f.month ? " selected" : "") + ">" + App.esc(m.label) + (months.some((x) => x.value === m.value) ? "" : " (no grades)") + "</option>").join("");
      $("[data-reset]").hidden = f.period === "all" && !f.station_id && !f.shift_id;
    }

    async function load() {
      const mine = ++seq;
      syncControls();
      out.classList.add("is-loading");
      try {
        const r = await App.api("api/schedule.php", {
          action: "summary", staff_id: staffId, period: f.period, month: f.month, from: f.from, to: f.to,
          station_id: f.station_id || 0, shift_id: f.shift_id || 0,
        });
        if (mine !== seq) return;
        months = r.months || [];
        syncControls();
        render(r);
      } catch (e) {
        if (mine === seq) out.innerHTML = "<p class='notice notice-warn'>" + App.icon("alert") + "<span>" + App.esc(e.message) + "</span></p>";
      } finally {
        if (mine === seq) out.classList.remove("is-loading");
      }
    }

    function render(r) {
      const s = r.summary;
      const head = "<div class='gs-who'><span class='avatar'>" + App.esc(r.staff.initials) + "</span><div><strong>" + App.esc(r.staff.name) + "</strong><small>" + App.esc(r.staff.sub) +
        (r.staff.training ? " · training " + App.esc(r.staff.training) : "") + "</small></div><span class='gs-period'>" + App.esc(r.period_label) + "</span></div>";
      if (!s.count) {
        out.innerHTML = head + "<div class='empty'><div class='empty-icon'>" + App.icon("star") + "</div><h3>No grades here</h3><p>" +
          (s.ungraded ? s.ungraded + " finished shift" + (s.ungraded === 1 ? " is" : "s are") + " still waiting for a grade in this period." : "Nothing was graded for these filters. Try another month or clear the filters.") + "</p></div>";
        return;
      }
      // headline numbers
      const diff = s.cafe_average !== null ? Math.round((s.average - s.cafe_average) * 10) / 10 : null;
      const stats = "<div class='gs-stats'>" +
        "<div class='stat gs-avg tone-line-" + tone(s.average) + "'><span class='stat-label'>Average grade</span><span class='stat-value'>" + fmt1(s.average) + "<small>/100</small></span>" +
        "<span class='stat-note'>" + (diff === null ? "" : "Café average " + fmt1(s.cafe_average) + " · " + (diff === 0 ? "same as the café" : (diff > 0 ? "+" : "") + diff + " vs the café")) + "</span></div>" +
        "<div class='stat'><span class='stat-label'>Graded shifts</span><span class='stat-value'>" + s.count + "</span><span class='stat-note'>" +
        (s.ungraded ? s.ungraded + " still to grade" : "every finished shift graded") + (s.leave ? " · " + s.leave + " day" + (s.leave === 1 ? "" : "s") + " on leave" : "") + "</span></div>" +
        "<div class='stat'><span class='stat-label'>Highest</span><span class='stat-value tone-text-" + tone(s.highest) + "'>" + s.highest + "</span></div>" +
        "<div class='stat'><span class='stat-label'>Lowest</span><span class='stat-value tone-text-" + tone(s.lowest) + "'>" + s.lowest + "</span></div></div>";

      // how the grades spread across the four bands
      const bandNames = { ok: "90–100", info: "80–89", warn: "70–79", bad: "Below 70" };
      const bands = "<div class='gs-bands'><div class='gs-band-bar' role='img' aria-label='" + Object.keys(bandNames).map((k) => bandNames[k] + ": " + r.bands[k]).join(", ") + "'>" +
        Object.keys(bandNames).filter((k) => r.bands[k]).map((k) => "<span class='tone-" + k + "' style='flex:" + r.bands[k] + "' title='" + bandNames[k] + ": " + r.bands[k] + " shift" + (r.bands[k] === 1 ? "" : "s") + "'></span>").join("") +
        "</div><div class='gs-band-legend'>" + Object.keys(bandNames).map((k) => "<span><i class='tone-" + k + "'></i>" + bandNames[k] + " <b>" + r.bands[k] + "</b></span>").join("") + "</div></div>";

      // trend: months (click one to open it) or the days of one month
      const byMonth = r.trend_by === "month";
      const cafeLine = s.cafe_average !== null ? "<span class='gs-ref' style='bottom:" + s.cafe_average + "%' title='Café average " + fmt1(s.cafe_average) + "'><em>Café " + fmt1(s.cafe_average) + "</em></span>" : "";
      const labelEvery = r.trend.length > 16 ? Math.ceil(r.trend.length / 12) : 1;
      const trend = "<section class='gs-block'><h3>" + (byMonth ? "Average by month" : "Day by day") + (byMonth && r.trend.length > 1 ? " <span class='faint'>· click a month to open it</span>" : "") + "</h3>" +
        "<div class='gs-trend" + (r.trend.length > 16 ? " is-dense" : "") + "'><div class='gs-plot'>" + cafeLine +
        r.trend.map((t, i) => {
          const tip = t.title + ": " + (byMonth ? "average " + fmt1(t.avg) + " from " + t.count + " shift" + (t.count === 1 ? "" : "s") + " (" + t.min + "–" + t.max + ")" : t.avg + "/100");
          const inner = "<span class='gs-val'>" + (byMonth || r.trend.length <= 16 ? Math.round(t.avg) : "") + "</span><span class='gs-fill tone-" + tone(t.avg) + "' style='height:" + t.avg + "%'></span>";
          const tag = byMonth ? "button type='button' data-open-month='" + t.key + "'" : "span";
          return "<" + tag + " class='gs-col' title='" + App.esc(tip) + "' aria-label='" + App.esc(tip) + "'>" + inner + "<span class='gs-lab'>" + (i % labelEvery === 0 ? App.esc(t.label) : "") + "</span></" + tag.split(" ")[0] + ">";
        }).join("") + "</div></div></section>";

      // averages per station and per shift
      const rowsOf = (list, withColor) => list.map((x) => "<li><span class='gs-name'>" + (withColor ? "<i style='background:" + App.esc(x.color) + "'></i>" : "") + App.esc(x.name) + "</span>" +
        "<span class='gs-track'><span class='tone-" + tone(x.avg) + "' style='width:" + x.avg + "%'></span></span><b>" + fmt1(x.avg) + "</b><small>" + x.count + "×</small></li>").join("");
      const split = "<div class='gs-split'><section class='gs-block'><h3>By station</h3><ul class='gs-hbars'>" + (rowsOf(r.by_station, true) || "<li class='faint'>No stations recorded</li>") + "</ul></section>" +
        "<section class='gs-block'><h3>By shift</h3><ul class='gs-hbars'>" + (rowsOf(r.by_shift, false) || "<li class='faint'>No shifts recorded</li>") + "</ul></section></div>";

      // every graded shift
      const shown = showAll ? r.grades : r.grades.slice(0, 8);
      const list = "<section class='gs-block'><h3>Daily grades <span class='faint'>· " + r.grades.length + "</span></h3><ul class='grade-list gs-list'>" +
        shown.map((g, i) => "<li><span class='grade-pill tone-" + tone(g.grade) + "'>" + g.grade + "</span><div class='grow'><strong>" + App.esc(longDate(g.date)) + " · " + App.esc(g.shift) + "</strong>" +
          "<span class='duty-stations'>" + g.stations.map((st) => "<span class='station' style='--st:" + App.esc(st.color) + "'>" + App.esc(st.name) + "</span>").join("") + "</span>" +
          "<small>" + App.esc(g.remarks || "No remarks") + " · " + App.esc(g.grader) + "</small></div>" +
          (o.edit ? "<button type='button' class='btn btn-sm btn-ghost gs-edit' data-edit-grade='" + i + "' aria-label='Change the grade for " + App.esc(longDate(g.date)) + "'>" + App.icon("edit") + "Change</button>" : "") + "</li>").join("") + "</ul>" +
        (r.grades.length > shown.length ? "<button type='button' class='btn btn-sm' data-show-all style='margin-top:10px'>Show all " + r.grades.length + "</button>" : "") + "</section>";

      out.innerHTML = head + stats + bands + trend + split + list;
      out.querySelectorAll("[data-edit-grade]").forEach((b) => b.addEventListener("click", () => {
        const g = shown[Number(b.dataset.editGrade)];
        o.edit(g, r.staff.name.split(" ")[0], () => { changed = true; load(); });
      }));
      const more = out.querySelector("[data-show-all]");
      if (more) more.onclick = () => { showAll = true; render(r); };
      out.querySelectorAll("[data-open-month]").forEach((b) => b.addEventListener("click", () => {
        f.period = "month"; f.month = b.dataset.openMonth;
        body.querySelector("[name=gs_period][value=month]").checked = true;
        showAll = false; load();
      }));
    }

    body.querySelectorAll("[name=gs_period]").forEach((r) => r.addEventListener("change", () => {
      f.period = r.value;
      if (f.period === "month" && !months.some((m) => m.value === f.month) && months.length) f.month = months[0].value;
      showAll = false;
      if (f.period === "range" && !f.from && !f.to) { syncControls(); $("[name=gs_from]").focus(); return; }
      load();
    }));
    $("[name=gs_month]").addEventListener("change", (e) => { f.month = e.target.value; showAll = false; load(); });
    body.querySelectorAll("[data-month-step]").forEach((b) => b.addEventListener("click", () => { f.month = shiftMonth(f.month, Number(b.dataset.monthStep)); showAll = false; load(); }));
    ["from", "to"].forEach((k) => $("[name=gs_" + k + "]").addEventListener("change", (e) => { f[k] = e.target.value; showAll = false; load(); }));
    $("[name=gs_station]").addEventListener("change", (e) => { f.station_id = e.target.value; showAll = false; load(); });
    $("[name=gs_shift]").addEventListener("change", (e) => { f.shift_id = e.target.value; showAll = false; load(); });
    $("[data-reset]").addEventListener("click", () => {
      Object.assign(f, { period: "all", from: "", to: "", station_id: "", shift_id: "" });
      body.querySelector("[name=gs_period][value=all]").checked = true;
      $("[name=gs_from]").value = ""; $("[name=gs_to]").value = "";
      $("[name=gs_station]").value = ""; $("[name=gs_shift]").value = "";
      showAll = false; load();
    });
    load();
  }

  window.GradeSummary = { open };
})();
