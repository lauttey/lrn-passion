/* ==========================================================================
   Admin schedule: assign days (shift + stations, or leave), change or remove
   them, switch days to Automatic, and grade finished shifts from 0 to 100.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const staffName = (id) => (P.staff.find((s) => s.id === Number(id)) || {}).name || "Staff";
  const dayName = (iso) => new Date(iso + "T00:00:00").toLocaleDateString("en-PH", { weekday: "short", month: "short", day: "numeric" });

  function dutyDialog(d) {
    const editing = !!d.id;
    const body =
      "<div class='segmented duty-type' role='radiogroup' aria-label='Type of day'>" +
      "<label><input type='radio' name='duty_type' value='WORK'" + (d.type !== "LEAVE" ? " checked" : "") + "><span>Work shift</span></label>" +
      "<label><input type='radio' name='duty_type' value='LEAVE'" + (d.type === "LEAVE" ? " checked" : "") + "><span>On leave</span></label></div>" +
      "<div data-work>" +
      "<div class='field' style='margin-top:16px'><span class='label'>Shift</span><div class='choices shift-choices'>" +
      P.shifts.map((s, i) => "<label class='choice'><input type='radio' name='shift_id' value='" + s.id + "'" + ((d.shift ? d.shift === s.id : i === 0) ? " checked" : "") + "><span class='choice-body'><span class='choice-title'>" + App.esc(s.name) + "</span><span class='choice-sub'>" + App.esc(s.span) + "</span></span></label>").join("") +
      "</div></div>" +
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
    const sync = () => { work.hidden = (f.querySelector("[name=duty_type]:checked") || {}).value === "LEAVE"; };
    f.querySelectorAll("[name=duty_type]").forEach((r) => r.addEventListener("change", sync));
    sync();
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    const rm = dlg.foot.querySelector("[data-remove]");
    if (rm) rm.onclick = async () => {
      if (!(await App.confirm({ title: "Take this day off the schedule?", text: staffName(d.staff) + " will show as off on " + dayName(d.date) + ". The change is kept in the activity log.", confirm: "Take it off", danger: true }))) return;
      try { await App.api("api/schedule.php", { action: "remove", assignment_id: d.id }); App.reloadWith(staffName(d.staff) + " is off on " + dayName(d.date) + "."); }
      catch (e) { App.fail(e); }
    };
    f.onsubmit = (e) => {
      e.preventDefault();
      const data = App.formData(f);
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          await App.api("api/schedule.php", { action: "save", staff_id: d.staff, duty_date: d.date, duty_type: data.duty_type, shift_id: data.shift_id, station_ids: data.station_ids || [], notes: data.notes });
          App.reloadWith(data.duty_type === "LEAVE" ? staffName(d.staff) + " is on leave on " + dayName(d.date) + "." : staffName(d.staff) + " is on the schedule for " + dayName(d.date) + ".");
        } catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

  function gradeDialog(btn) {
    const current = btn.dataset.value ? Number(btn.dataset.value) : null;
    const scale = [100, 95, 90, 85, 80, 75, 70, 60, 50];
    const dlg = App.dialog({
      title: (current !== null ? "Change the grade" : "Rate " + btn.dataset.who + "'s shift") + (btn.dataset.day ? " · " + btn.dataset.day : ""),
      body: "<p class='muted'>Daily grade from 0 to 100 for how the shift went.</p>" +
        "<div class='grade-entry'><input class='input grade-input' type='number' min='0' max='100' step='1' inputmode='numeric' aria-label='Grade from 0 to 100' value='" + (current !== null ? current : "") + "'><span>/ 100</span></div>" +
        "<div class='grade-scale' role='group' aria-label='Quick grades'>" + scale.map((n) => "<button type='button' class='btn btn-sm' data-g='" + n + "'>" + n + "</button>").join("") + "</div>" +
        "<div class='field' style='margin-top:14px'><label for='g-rem'>Remarks <span class='faint'>(optional, the scholar sees them)</span></label><textarea class='textarea' id='g-rem' rows='2' maxlength='500' placeholder='e.g. Fast during the lunch rush, keep the station cleaner'>" + App.esc(btn.dataset.remarks || "") + "</textarea></div>" +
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
          await App.api("api/schedule.php", { action: "grade", assignment_id: Number(btn.dataset.grade), grade: input.value, remarks: dlg.body.querySelector("#g-rem").value });
          App.reloadWith("Grade saved: " + input.value + "/100.");
        } catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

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

  document.addEventListener("click", (e) => {
    const add = e.target.closest("[data-add-duty]");
    if (add) { dutyDialog({ staff: Number(add.dataset.addDuty), date: add.dataset.date, type: "WORK", stations: [] }); return; }
    const g = e.target.closest("[data-grade]");
    if (g) { gradeDialog(g); return; }
    const ed = e.target.closest("[data-edit-duty]");
    if (ed) dutyDialog(JSON.parse(ed.dataset.editDuty));
  });
})();
