/* ==========================================================================
   Admin schedule: assign days (shift + stations, or leave), change or remove
   them, switch days to Automatic, grade finished shifts from 0 to 100, and
   open anyone's grade summary (all time, by month or a date range).
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const staffName = (id) => (P.staff.find((s) => s.id === Number(id)) || {}).name || "Staff";
  const dayName = (iso) => new Date(iso + "T00:00:00").toLocaleDateString("en-PH", { weekday: "short", month: "short", day: "numeric" });

  function dutyDialog(d) {
    const editing = !!d.id;
    const hours = (P.cafeHours || {})[d.date] || null;
    const body =
      "<div class='segmented duty-type' role='radiogroup' aria-label='Type of day'>" +
      "<label><input type='radio' name='duty_type' value='WORK'" + (d.type !== "LEAVE" ? " checked" : "") + "><span>Work shift</span></label>" +
      "<label><input type='radio' name='duty_type' value='LEAVE'" + (d.type === "LEAVE" ? " checked" : "") + "><span>On leave</span></label></div>" +
      "<div data-work>" +
      "<div class='field' style='margin-top:16px'><span class='label'>Shift</span><div class='choices shift-choices'>" +
      P.shifts.map((s, i) => "<label class='choice'><input type='radio' name='shift_id' value='" + s.id + "'" + ((d.shift ? d.shift === s.id : i === 0) ? " checked" : "") + "><span class='choice-body'><span class='choice-title'>" + App.esc(s.name) + "</span><span class='choice-sub'>" + App.esc(s.span) + "</span></span></label>").join("") +
      // Whole day: the café's opening to closing time on this date; Custom: type the hours
      "<label class='choice" + (hours ? "" : " is-disabled") + "' title='" + (hours ? "Passion's hours on " + dayName(d.date) : "Passion is closed on " + dayName(d.date)) + "'><input type='radio' name='shift_id' value='whole'" + (d.shift === "whole" ? " checked" : "") + (hours ? "" : " disabled") + ">" +
      "<span class='choice-body'><span class='choice-title'>Whole day</span><span class='choice-sub'>" + (hours ? App.esc(hours.span) + (hours.half ? " (half day)" : "") : "Closed that day") + "</span></span></label>" +
      "<label class='choice'><input type='radio' name='shift_id' value='custom'" + (d.shift === "custom" ? " checked" : "") + "><span class='choice-body'><span class='choice-title'>Custom</span><span class='choice-sub'>Set the times</span></span></label>" +
      "</div><div class='custom-hours' data-custom-hours hidden>" +
      "<div class='field'><label for='duty-from'>From</label><input class='input' type='time' id='duty-from' name='start_time' step='900' value='" + App.esc(d.from || (hours ? hours.from : "09:00")) + "'></div>" +
      "<div class='field'><label for='duty-to'>To</label><input class='input' type='time' id='duty-to' name='end_time' step='900' value='" + App.esc(d.to || (hours ? hours.to : "17:00")) + "'></div>" +
      "<p class='small muted custom-hours-len' data-custom-len></p></div></div>" +
      "<div class='field' style='margin-top:14px'><span class='label'>Stations <span class='faint'>(one or more)</span></span><div class='station-picks'>" +
      P.stations.map((s) => "<label class='station-pick' style='--st:" + App.esc(s.color) + "' title='" + App.esc(s.desc || "") + "'><input type='checkbox' name='station_ids' value='" + s.id + "'" + ((d.stations || []).includes(s.id) ? " checked" : "") + "><span>" + App.esc(s.name) + "</span></label>").join("") +
      "</div></div></div>" +
      "<div class='field' style='margin-top:14px'><label for='duty-notes'>Notes <span class='faint'>(optional)</span></label><input class='input' id='duty-notes' name='notes' maxlength='255' value='" + App.esc(d.notes || "") + "' placeholder='e.g. Covers the lunch rush, family leave'></div>" +
      "<p class='form-error'></p>";
    const dlg = App.dialog({
      title: staffName(d.staff) + " · " + dayName(d.date), body, autofocus: false,
      actions: [(editing ? "<button type='button' class='btn btn-ghost' data-remove" + (d.graded ? " disabled title='Graded shifts stay on the schedule'" : "") + " style='margin-right:auto'>Take off the schedule</button>" : ""),
        "<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (editing ? "Save changes" : "Add to schedule") + "</button>"].filter(Boolean),
    });
    const f = dlg.form;
    const work = f.querySelector("[data-work]");
    const custom = f.querySelector("[data-custom-hours]");
    const len = f.querySelector("[data-custom-len]");
    const sync = () => {
      work.hidden = (f.querySelector("[name=duty_type]:checked") || {}).value === "LEAVE";
      custom.hidden = (f.querySelector("[name=shift_id]:checked") || {}).value !== "custom";
      const [a, b] = [f.start_time.value, f.end_time.value].map((t) => { const m = /^(\d\d):(\d\d)/.exec(t || ""); return m ? Number(m[1]) * 60 + Number(m[2]) : null; });
      len.textContent = a === null || b === null ? "" : b <= a ? "The end time has to be after the start time." : Math.floor((b - a) / 60) + " h" + ((b - a) % 60 ? " " + ((b - a) % 60) + " min" : "") + " shift";
      len.classList.toggle("bad-text", a !== null && b !== null && b <= a);
    };
    f.querySelectorAll("[name=duty_type], [name=shift_id], [name=start_time], [name=end_time]").forEach((r) => r.addEventListener(r.type === "time" ? "input" : "change", sync));
    sync();
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    const rm = dlg.foot.querySelector("[data-remove]");
    if (rm) rm.onclick = async () => {
      if (!(await App.confirm({ title: "Are you sure you want to delete " + staffName(d.staff) + "'s duty on " + dayName(d.date) + "?", text: staffName(d.staff) + " will show as off on " + dayName(d.date) + ". The change is kept in the activity log.", confirm: "Delete duty", danger: true }))) return;
      try { await App.api("api/schedule.php", { action: "remove", assignment_id: d.id }); App.reloadWith(staffName(d.staff) + " is off on " + dayName(d.date) + "."); }
      catch (e) { App.fail(e); }
    };
    f.onsubmit = (e) => {
      e.preventDefault();
      const data = App.formData(f);
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          await App.api("api/schedule.php", { action: "save", staff_id: d.staff, duty_date: d.date, duty_type: data.duty_type, shift_id: data.shift_id, start_time: data.start_time, end_time: data.end_time, station_ids: data.station_ids || [], notes: data.notes });
          App.reloadWith(data.duty_type === "LEAVE" ? staffName(d.staff) + " is on leave on " + dayName(d.date) + "." : staffName(d.staff) + " is on the schedule for " + dayName(d.date) + ".");
        } catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

  // btn: the Rate button or grade pill (its data-*), or a plain object with the same keys.
  // onSaved: called after saving instead of reloading the page (used by the grade summary pop-up).
  function gradeDialog(btn, onSaved) {
    const ds = btn.dataset || btn;
    const current = ds.value !== undefined && ds.value !== "" ? Number(ds.value) : null;
    const scale = [100, 95, 90, 85, 80, 75, 70, 60, 50];
    const dlg = App.dialog({
      title: (current !== null ? "Change " + (ds.who ? ds.who + "'s" : "the") + " grade" : "Rate " + ds.who + "'s shift") + (ds.day ? " · " + ds.day : ""),
      body: "<p class='muted'>Daily grade from 0 to 100 for how the shift went.</p>" +
        "<div class='grade-entry'><input class='input grade-input' type='number' min='0' max='100' step='1' inputmode='numeric' aria-label='Grade from 0 to 100' value='" + (current !== null ? current : "") + "'><span>/ 100</span></div>" +
        "<div class='grade-scale' role='group' aria-label='Quick grades'>" + scale.map((n) => "<button type='button' class='btn btn-sm' data-g='" + n + "'>" + n + "</button>").join("") + "</div>" +
        "<div class='field' style='margin-top:14px'><label for='g-rem'>Remarks <span class='faint'>(optional, the scholar sees them)</span></label><textarea class='textarea' id='g-rem' rows='2' maxlength='500' placeholder='e.g. Fast during the lunch rush, keep the station cleaner'>" + App.esc(ds.remarks || "") + "</textarea></div>" +
        "<p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>Save grade</button>"],
    });
    const input = dlg.body.querySelector(".grade-input");
    dlg.body.querySelectorAll("[data-g]").forEach((b) => b.addEventListener("click", () => { input.value = b.dataset.g; input.focus(); }));
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      App.busy(dlg.form.querySelector("[type=submit]"), async () => {
        try {
          await App.api("api/schedule.php", { action: "grade", assignment_id: Number(ds.grade), grade: input.value, remarks: dlg.body.querySelector("#g-rem").value });
          const msg = (current !== null && current !== Number(input.value) ? "Grade changed from " + current + " to " : "Grade saved: ") + input.value + "/100.";
          if (onSaved) { dlg.close(); App.toast(msg); onSaved(); } else App.reloadWith(msg);
        } catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

  // grade summary pop-up (click a name): scripts/grade-summary.js, here with grade editing
  const summaryDialog = (staffId) => window.GradeSummary.open(staffId, {
    name: staffName(staffId), stations: P.stations, shifts: P.shifts,
    edit: (g, who, done) => gradeDialog({ grade: g.assignment_id, value: g.grade, remarks: g.remarks, who, day: dayName(g.date) }, done),
  });

  // Automatic: plan the day from everyone's last work day, or hand it back to the admin
  document.querySelectorAll("[data-auto-day]").forEach((box) => box.addEventListener("change", async () => {
    const on = box.checked;
    const day = box.dataset.dayName;
    box.disabled = true;
    try {
      const r = await App.api("api/schedule.php", { action: "auto_day", date: box.dataset.autoDay, on: on ? 1 : 0 });
      let msg;
      if (!on) {
        msg = day + " is set by hand again. Its duties stay on the schedule for you to change.";
      } else {
        const parts = [r.filled + " dut" + (r.filled === 1 ? "y" : "ies") + " filled in"];
        if (r.kept) parts.push(r.kept + " set by hand kept");
        if (r.leave) parts.push(r.leave + " on leave");
        msg = day + " is Automatic: " + parts.join(", ") + ".";
        if (r.no_history && r.no_history.length) msg += " No recent shift to continue from: " + r.no_history.join(", ") + ".";
      }
      App.reloadWith(msg);
    } catch (e) {
      box.checked = !on;
      box.disabled = false;
      App.fail(e);
    }
  }));

  // ---------- drag a duty to another day or person (drop it on a free "+" cell) ----------
  let dragged = false;   // a drag just ended: the click that follows must not open the duty dialog
  document.addEventListener("pointerdown", (e) => {
    const card = e.target.closest(".duty-edit[data-edit-duty], .duty-leave[data-edit-duty]");
    if (!card || e.button > 0 || e.target.closest("[data-grade]")) return;
    const d = JSON.parse(card.dataset.editDuty);
    const x0 = e.clientX, y0 = e.clientY;
    let ghost = null, over = null;
    const move = (ev) => {
      if (!ghost) {
        if (Math.abs(ev.clientX - x0) + Math.abs(ev.clientY - y0) < 8) return;   // still a click
        if (d.graded) { end(); App.toast("This shift already has a grade, so it stays where it is.", "error"); return; }
        const box = (card.closest(".duty") || card).getBoundingClientRect();
        ghost = (card.closest(".duty") || card).cloneNode(true);
        ghost.className += " duty-ghost";
        ghost.style.width = box.width + "px";
        document.body.appendChild(ghost);
        document.body.classList.add("is-moving-duty");
      }
      ghost.style.left = ev.clientX + 8 + "px";
      ghost.style.top = ev.clientY + 8 + "px";
      ghost.hidden = true;
      const t = document.elementFromPoint(ev.clientX, ev.clientY);
      ghost.hidden = false;
      const cell = t && t.closest(".duty-off[data-add-duty]");
      if (over && over !== cell) over.classList.remove("is-drop");
      over = cell;
      if (over) over.classList.add("is-drop");
    };
    const end = async () => {
      document.removeEventListener("pointermove", move);
      document.removeEventListener("pointerup", end);
      document.removeEventListener("pointercancel", end);
      if (!ghost) return;
      ghost.remove();
      document.body.classList.remove("is-moving-duty");
      dragged = true;
      setTimeout(() => { dragged = false; }, 0);
      if (!over) return;
      over.classList.remove("is-drop");
      const to = { staff: Number(over.dataset.addDuty), date: over.dataset.date };
      try {
        await App.api("api/schedule.php", { action: "move", assignment_id: d.id, staff_id: to.staff, duty_date: to.date });
        App.reloadWith("Moved " + staffName(d.staff) + "'s " + dayName(d.date) + " duty to " + (to.staff !== d.staff ? staffName(to.staff) + " on " : "") + dayName(to.date) + ".");
      } catch (err) { App.fail(err); }
    };
    document.addEventListener("pointermove", move);
    document.addEventListener("pointerup", end);
    document.addEventListener("pointercancel", end);
  });

  document.addEventListener("click", (e) => {
    if (dragged) { e.preventDefault(); e.stopPropagation(); return; }
    const who = e.target.closest("[data-staff-summary]");
    if (who) { summaryDialog(Number(who.dataset.staffSummary)); return; }
    const add = e.target.closest("[data-add-duty]");
    if (add) { dutyDialog({ staff: Number(add.dataset.addDuty), date: add.dataset.date, type: "WORK", stations: [] }); return; }
    const g = e.target.closest("[data-grade]");
    if (g) { gradeDialog(g); return; }
    const ed = e.target.closest("[data-edit-duty]");
    if (ed) dutyDialog(JSON.parse(ed.dataset.editDuty));
  });
})();
