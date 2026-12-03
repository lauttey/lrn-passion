/* ==========================================================================
   Admin: Stations (pages/admin/stations.php). Add and edit stations (name,
   short label, color, description) and move them up or down; the order is
   the Automatic rotation. Archive and Delete use the shared buttons in
   scripts/app.js (App.removeRow → api/archive.php).
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const api = (body) => App.api("api/stations.php", body);
  const reloadAt = (hash, msg) => { if (msg) App.flash(msg); if (hash) location.hash = hash; location.reload(); };

  // colors that read well as chips on the schedule (white text is never used: the chip tints the color)
  const PRESETS = ["#7A4A2A", "#C8336B", "#B07A12", "#8A4FA8", "#B5562F", "#2F6E80", "#3F7A4E", "#3B5BA5", "#6B6B6B", "#A23B3B"];

  const shortFrom = (name) => {
    const first = (name || "").trim().split(/\s+/)[0] || "";
    return first.replace(/[^\p{L}\p{N}&-]/gu, "").slice(0, 12);
  };

  function stationDialog(st) {
    const color = (st && st.color) || PRESETS.find((c) => !(P.stations || []).some((s) => s.color.toUpperCase() === c)) || PRESETS[0];
    const dlg = App.dialog({
      title: st ? "Edit " + st.name : "Add a station",
      body:
        "<div class='field'><label for='st-name'>Name</label><input class='input' id='st-name' name='station_name' maxlength='60' required value='" + App.esc(st ? st.name : "") + "' placeholder='e.g. Barista bar'></div>" +
        "<div class='field' style='margin-top:12px'><label for='st-short'>Short label <span class='faint'>(up to 12 characters, for small schedule cells)</span></label><input class='input' id='st-short' name='short_name' maxlength='12' required value='" + App.esc(st ? st.short : "") + "' placeholder='e.g. Bar'></div>" +
        "<div class='field' style='margin-top:12px'><span class='label'>Color</span><div class='station-colors'>" +
          PRESETS.map((c) => "<button type='button' class='station-color' style='--st:" + c + "' data-color='" + c + "' aria-label='Use " + c + "' title='" + c + "'></button>").join("") +
          "<label class='station-color-custom' title='Pick any color'><input type='color' name='color_hex' value='" + App.esc(color) + "' aria-label='Pick any color'></label></div></div>" +
        "<div class='field' style='margin-top:12px'><label for='st-desc'>What the station does <span class='faint'>(optional, shown when you hover it on the schedule)</span></label><input class='input' id='st-desc' name='description' maxlength='255' value='" + App.esc(st && st.desc ? st.desc : "") + "' placeholder='e.g. Espresso drinks, tea and juices'></div>" +
        "<div class='field' style='margin-top:14px'><span class='label'>On the schedule</span><div class='station-preview' data-preview></div></div>" +
        "<p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (st ? "Save" : "Add station") + "</button>"],
    });
    const f = dlg.form;
    const nameEl = f.querySelector("[name=station_name]");
    const shortEl = f.querySelector("[name=short_name]");
    const colorEl = f.querySelector("[name=color_hex]");
    let shortTouched = !!st;
    const paint = () => {
      const c = colorEl.value.toUpperCase();
      f.querySelectorAll("[data-color]").forEach((b) => b.setAttribute("aria-pressed", b.dataset.color === c ? "true" : "false"));
      f.querySelector("[data-preview]").innerHTML =
        "<span class='station' style='--st:" + App.esc(c) + "'>" + App.esc(nameEl.value.trim() || "Station name") + "</span>" +
        "<span class='station' style='--st:" + App.esc(c) + "'>" + App.esc(shortEl.value.trim() || "Short") + "</span>";
    };
    nameEl.addEventListener("input", () => { if (!shortTouched) shortEl.value = shortFrom(nameEl.value); paint(); });
    shortEl.addEventListener("input", () => { shortTouched = shortEl.value.trim() !== ""; paint(); });
    colorEl.addEventListener("input", paint);
    f.querySelectorAll("[data-color]").forEach((b) => b.addEventListener("click", () => { colorEl.value = b.dataset.color.toLowerCase(); paint(); }));
    paint();
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          const r = await api(Object.assign({ action: "save", station_id: st ? st.id : 0 }, d));
          reloadAt("st" + r.station_id, (st ? "Saved " : "Added ") + d.station_name.trim() + ".");
        } catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

  document.addEventListener("click", async (e) => {
    const t = e.target.closest("[data-add-station], [data-edit-station], [data-move-station]");
    if (!t || t.disabled) return;
    try {
      if (t.matches("[data-add-station]")) stationDialog(null);
      else if (t.dataset.editStation) stationDialog((P.stations || []).find((s) => s.id === Number(t.dataset.editStation)));
      else if (t.dataset.moveStation) {
        await App.busy(t, () => api({ action: "move", station_id: Number(t.dataset.moveStation), dir: Number(t.dataset.dir) }));
        reloadAt("st" + t.dataset.moveStation);
      }
    } catch (ex) { App.fail(ex); }
  });
})();
