/* ==========================================================================
   Home page builder: sections (add, design, text, show/hide, order, remove),
   carousel slides, featured products, events, gallery photos, photo and video
   uploads, and the live preview at desktop, tablet and phone widths.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const OPEN_KEY = "passion.builder.open";
  const api = (body) => App.api("api/home.php", body);
  const url = (path) => (path ? App.url(path) : "");
  const reloadKeep = (msg, openId) => {
    try { if (openId) sessionStorage.setItem(OPEN_KEY, String(openId)); } catch (e) { /* off */ }
    if (msg) App.flash(msg);
    location.reload();
  };
  const secOf = (el) => el.closest("[data-sec]");
  const secId = (el) => Number(secOf(el).dataset.sec);

  // ---------- open / close editors ----------
  function setOpen(item, open) {
    item.querySelector(".sec-item-body").hidden = !open;
    item.querySelector("[data-sec-open]").setAttribute("aria-expanded", open ? "true" : "false");
    item.classList.toggle("is-open", open);
    try { if (open) sessionStorage.setItem(OPEN_KEY, item.dataset.sec); else if (sessionStorage.getItem(OPEN_KEY) === item.dataset.sec) sessionStorage.removeItem(OPEN_KEY); } catch (e) { /* off */ }
  }
  document.querySelectorAll("[data-sec]").forEach((item) => {
    item.querySelector("[data-sec-open]").addEventListener("click", () => setOpen(item, item.querySelector(".sec-item-body").hidden));
  });
  try {
    const keep = sessionStorage.getItem(OPEN_KEY);
    const item = keep && document.querySelector("[data-sec='" + keep + "']");
    if (item) { setOpen(item, true); setTimeout(() => item.scrollIntoView({ block: "start", behavior: "instant" }), 30); }
  } catch (e) { /* off */ }

  // ---------- photos and videos ----------
  const mediaHtml = (name, path, kind, label) =>
    "<div class='field media-field' data-media data-kind='" + kind + "'><span class='label'>" + App.esc(label) + "</span><div class='media-pick'>" +
    "<span class='mini-thumb'>" + (path ? (kind === "video" ? "<video src='" + App.esc(url(path)) + "' muted></video>" : "<img src='" + App.esc(url(path)) + "' alt=''>") : App.icon("image")) + "</span>" +
    "<div class='stack-sm'><input type='hidden' name='" + name + "' value='" + App.esc(path || "") + "'><div class='row-wrap'>" +
    "<label class='btn btn-sm'>" + App.icon("upload") + "Upload<input type='file' accept='" + (kind === "video" ? "video/mp4,video/webm" : "image/jpeg,image/png,image/webp,image/gif") + "' data-media-file hidden></label>" +
    "<button type='button' class='btn btn-sm btn-ghost' data-media-lib>" + App.icon("image") + "Choose</button>" +
    "<button type='button' class='btn btn-sm btn-ghost' data-media-clear" + (path ? "" : " hidden") + ">Remove</button></div>" +
    "<small class='faint' data-media-name>" + App.esc(path ? path.split("/").pop() : (kind === "video" ? "MP4 or WebM, up to 40 MB" : "JPG, PNG or WebP, up to 8 MB")) + "</small></div></div>" +
    "<div class='media-grid' data-media-grid hidden></div></div>";
  function setMedia(box, path) {
    const kind = box.dataset.kind;
    box.querySelector("input[type=hidden]").value = path || "";
    box.querySelector(".mini-thumb").innerHTML = path ? (kind === "video" ? "<video src='" + App.esc(url(path)) + "' muted></video>" : "<img src='" + App.esc(url(path)) + "' alt=''>") : App.icon("image");
    box.querySelector("[data-media-name]").textContent = path ? path.split("/").pop() : "Nothing chosen";
    const clear = box.querySelector("[data-media-clear]");
    if (clear) clear.hidden = !path;
    box.dispatchEvent(new CustomEvent("media:change", { bubbles: true, detail: path }));
  }
  document.addEventListener("change", async (e) => {
    const input = e.target.closest("[data-media-file]");
    if (!input || !input.files[0]) return;
    const box = input.closest("[data-media]");
    const name = box.querySelector("[data-media-name]");
    name.textContent = "Uploading " + input.files[0].name + "…";
    try { const r = await App.upload(input.files[0], box.dataset.kind, "Home page"); setMedia(box, r.path); }
    catch (ex) { name.textContent = ex.message; App.fail(ex); }
    finally { input.value = ""; }
  });
  document.addEventListener("click", async (e) => {
    const lib = e.target.closest("[data-media-lib]");
    const clr = e.target.closest("[data-media-clear]");
    if (clr) { setMedia(clr.closest("[data-media]"), ""); return; }
    if (!lib) return;
    const box = lib.closest("[data-media]");
    const grid = box.querySelector("[data-media-grid]");
    if (!grid.hidden) { grid.hidden = true; return; }
    grid.hidden = false;
    grid.innerHTML = "<p class='muted small'>Loading…</p>";
    try {
      const r = await App.api("api/upload.php", { action: "library", kind: box.dataset.kind });
      grid.innerHTML = r.files.length ? r.files.map((f) => "<button type='button' data-pick='" + App.esc(f.path) + "' title='" + App.esc(f.name) + "'>" +
        (box.dataset.kind === "video" ? "<video src='" + App.esc(f.url) + "' muted></video>" : "<img src='" + App.esc(f.url) + "' alt='' loading='lazy'>") + "</button>").join("") : "<p class='muted small'>Nothing uploaded yet.</p>";
      grid.querySelectorAll("[data-pick]").forEach((b) => b.addEventListener("click", () => { setMedia(box, b.dataset.pick); grid.hidden = true; }));
    } catch (ex) { grid.innerHTML = "<p class='form-error'>" + App.esc(ex.message) + "</p>"; }
  });

  // ---------- sections ----------
  document.querySelectorAll("[data-sec-form]").forEach((f) => f.addEventListener("submit", (e) => {
    e.preventDefault();
    const item = secOf(f);
    const d = App.formData(f);
    const body = { action: "update_section", id: secId(f), template_code: d.template_code };
    ["heading", "subheading", "body", "image_path"].forEach((k) => { if (k in d) body[k] = d[k]; });
    const settings = {};
    if ("autoplay" in d) settings.autoplay = !!d.autoplay;
    if ("min_rating" in d) settings.min_rating = Number(d.min_rating);
    if (f.querySelector("[name=show_past]")) { settings.show_past = !!d.show_past; settings.past_count = Number(d.past_count || 6); }
    if (f.querySelector("[data-stat-value]")) {
      settings.stats = [0, 1, 2].map((i) => [f.querySelector("[data-stat-value='" + i + "']").value.trim(), f.querySelector("[data-stat-label='" + i + "']").value.trim()]).filter((s) => s[0] || s[1]);
    }
    const stepList = f.querySelector("[data-steps]");
    if (stepList) {
      settings.steps = [...stepList.querySelectorAll("[data-step]")].map((li) => ({
        icon: li.querySelector("[data-step-icon]").value, title: li.querySelector("[data-step-title]").value.trim(), text: li.querySelector("[data-step-text]").value.trim(),
      })).filter((st) => st.title || st.text);
      settings.button_label = (d.button_label || "").trim();
    }
    if (Object.keys(settings).length) body.settings = settings;
    App.busy(f.querySelector("[type=submit]"), async () => {
      try { await api(body); reloadKeep(item.querySelector("h3").textContent + " saved.", item.dataset.sec); }
      catch (ex) { App.fail(ex); }
    });
  }));

  // ---------- How to order: the steps editor ----------
  function syncSteps(list) {
    const rows = [...list.querySelectorAll("[data-step]")];
    rows.forEach((li, i) => {
      li.querySelector("[data-step-num]").textContent = i + 1;
      li.querySelector("[data-step-move='-1']").disabled = i === 0;
      li.querySelector("[data-step-move='1']").disabled = i === rows.length - 1;
      li.querySelector("[data-step-remove]").disabled = rows.length <= 2;
    });
    const add = list.parentElement.querySelector("[data-step-add]");
    add.disabled = rows.length >= 6;
    add.title = rows.length >= 6 ? "Up to 6 steps" : "";
  }
  document.querySelectorAll("[data-steps]").forEach((list) => {
    const field = list.parentElement;
    syncSteps(list);
    field.querySelector("[data-step-add]").addEventListener("click", () => {
      list.appendChild(field.querySelector("[data-step-template]").content.firstElementChild.cloneNode(true));
      syncSteps(list);
      list.lastElementChild.querySelector("[data-step-title]").focus();
    });
    list.addEventListener("click", (e) => {
      const li = e.target.closest("[data-step]");
      if (!li) return;
      const mv = e.target.closest("[data-step-move]");
      if (mv) {
        if (mv.dataset.stepMove === "-1" && li.previousElementSibling) li.parentNode.insertBefore(li, li.previousElementSibling);
        else if (mv.dataset.stepMove === "1" && li.nextElementSibling) li.parentNode.insertBefore(li.nextElementSibling, li);
        syncSteps(list);
        mv.focus();
      } else if (e.target.closest("[data-step-remove]")) {
        const title = li.querySelector("[data-step-title]").value.trim();
        App.confirm({ title: "Are you sure you want to delete " + (title ? "the step \u201c" + title + "\u201d" : "this step") + "?", text: "It's taken off How to order when you save the section.", confirm: "Delete step", danger: true })
          .then((ok) => { if (ok) { li.remove(); syncSteps(list); } });
      }
    });
    // the small icon beside each step follows the chosen icon
    list.addEventListener("change", (e) => {
      const sel = e.target.closest("[data-step-icon]");
      if (!sel) return;
      sel.closest("[data-step]").querySelector("[data-step-preview]").innerHTML = (window.PAGE.stepIcons || {})[sel.value] || "";
    });
  });

  document.addEventListener("click", async (e) => {
    const t = e.target.closest("[data-sec-move], [data-sec-visible], [data-sec-remove]");
    if (!t) return;
    const item = secOf(t);
    const label = item.querySelector("h3").textContent;
    try {
      if (t.dataset.secMove) { await api({ action: "move_section", id: secId(t), dir: Number(t.dataset.secMove) }); reloadKeep("", null); }
      else if (t.dataset.secVisible !== undefined) {
        const on = t.dataset.secVisible === "1";
        await api({ action: "visible", id: secId(t), on: on ? 1 : 0 });
        reloadKeep(label + (on ? " is shown on the page." : " is hidden from the page."), null);
      } else if (t.matches("[data-sec-remove]")) {
        if (!(await App.confirm({ title: "Are you sure you want to delete the " + label + " section?", text: "It leaves the home page and is archived with its content. Add the same type again to bring it back.", confirm: "Delete section", danger: true }))) return;
        await api({ action: "remove_section", id: secId(t) });
        try { sessionStorage.removeItem(OPEN_KEY); } catch (ex) { /* off */ }
        reloadKeep(label + " was removed.", null);
      }
    } catch (ex) { App.fail(ex); }
  });

  // add a section: pick a type, then a design
  function addSection() {
    const types = P.types;
    const dlg = App.dialog({
      title: "Add a section", wide: true, autofocus: false,
      body: "<p class='muted'>Each type can be on the page once. A removed section comes back with its content.</p><div class='type-grid' style='margin-top:14px'>" +
        Object.keys(types).map((k) => {
          const on = P.present.includes(k);
          return "<button type='button' class='type-card' data-type='" + k + "'" + (on ? " disabled" : "") + "><strong>" + App.esc(types[k].label) + "</strong><small>" +
            App.esc(on ? "Already on the page" : types[k].desc) + "</small>" + "</button>";
        }).join("") + "</div>",
    });
    dlg.body.querySelectorAll("[data-type]:not([disabled])").forEach((b) => b.addEventListener("click", () => {
      const k = b.dataset.type;
      dlg.body.innerHTML = "<p class='muted'>Choose a design for " + App.esc(types[k].label) + ". You can change it later.</p><div class='tpl-grid' style='margin-top:14px'>" +
        Object.keys(types[k].templates).map((code, i) => "<label class='tpl'><input type='radio' name='tpl' value='" + code + "'" + (i === 0 ? " checked" : "") + "><span class='tpl-card'>" +
          P.thumbs[k][code] + "<strong>" + App.esc(types[k].templates[code].label) + "</strong><small>" + App.esc(types[k].templates[code].desc) + "</small></span></label>").join("") +
        "</div><div class='dialog-foot' style='margin:16px -20px -20px'><button type='button' class='btn' data-back>Back</button><button type='button' class='btn btn-primary' data-go>Add " + App.esc(types[k].label.toLowerCase()) + "</button></div>";
      dlg.body.querySelector("[data-back]").onclick = () => { dlg.close(); addSection(); };
      dlg.body.querySelector("[data-go]").onclick = (ev) => App.busy(ev.currentTarget, async () => {
        try {
          const r = await api({ action: "add_section", type: k, template: dlg.body.querySelector("[name=tpl]:checked").value });
          reloadKeep(types[k].label + (r.restored ? " is back with its content." : " was added at the bottom."), r.section_id);
        } catch (ex) { App.fail(ex); }
      });
    }));
  }
  const addBtn = document.querySelector("[data-add-section]");
  if (addBtn) addBtn.addEventListener("click", addSection);

  // ---------- carousel slides ----------
  const ANIM = [["FADE", "Fade"], ["SLIDE", "Slide in"], ["ZOOM", "Zoom"], ["KEN_BURNS", "Slow pan (Ken Burns)"], ["NONE", "None"]];
  const opt = (list, cur) => list.map(([v, l]) => "<option value='" + v + "'" + (v === cur ? " selected" : "") + ">" + l + "</option>").join("");
  const btnRow = (b) => "<div class='btn-row'><input class='input' data-b-label maxlength='40' placeholder='Order now' value='" + App.esc(b ? b.label : "") + "' aria-label='Button label'>" +
    "<input class='input' data-b-link list='link-targets' maxlength='255' placeholder='pages/customer/order.php or #menu' value='" + App.esc(b ? b.link_url : "") + "' aria-label='Button link'>" +
    "<select class='select' data-b-style aria-label='Button style'>" + opt([["PRIMARY", "Pink"], ["SECONDARY", "Outline"], ["LIGHT", "White"]], b ? b.button_style : "PRIMARY") + "</select>" +
    "<button type='button' class='icon-btn is-delete' data-b-x aria-label='Remove this button' title='Remove this button'>" + App.icon("trash") + "</button></div>";

  function slideDialog(s, carouselSec) {
    const isNew = !s;
    s = s || { slide_id: 0, slide_type: "IMAGE", heading: "", body: "", media_path: "", video_url: "", product_id: null, animation: "FADE", text_position: "LEFT", overlay: "DARK", duration_seconds: 6, is_visible: 1, buttons: [] };
    const body =
      "<div class='segmented' role='radiogroup' aria-label='Slide type'>" + [["IMAGE", "Photo"], ["VIDEO", "Video"], ["PRODUCT", "Product"]].map(([v, l]) =>
        "<label><input type='radio' name='slide_type' value='" + v + "'" + (s.slide_type === v ? " checked" : "") + "><span>" + l + "</span></label>").join("") + "</div>" +
      "<div data-for='IMAGE' style='margin-top:14px'>" + mediaHtml("media_path_img", s.slide_type === "IMAGE" ? s.media_path : "", "image", "Photo") + "</div>" +
      "<div data-for='VIDEO' style='margin-top:14px'>" + mediaHtml("media_path_vid", s.slide_type === "VIDEO" ? s.media_path : "", "video", "Video file") +
      "<div class='field' style='margin-top:10px'><label for='sl-yt'>Or a video link</label><input class='input' id='sl-yt' name='video_url' maxlength='255' placeholder='https://www.youtube.com/watch?v=… or a link to an .mp4' value='" + App.esc(s.video_url || "") + "'><span class='help'>A file plays muted and loops. YouTube links play muted too.</span></div></div>" +
      "<div data-for='PRODUCT' class='field' style='margin-top:14px'><label for='sl-prod'>Product</label><select class='select' id='sl-prod' name='product_id'><option value=''>Choose…</option>" +
      P.products.map((p) => "<option value='" + p.id + "'" + (p.id === s.product_id ? " selected" : "") + ">" + App.esc(p.name) + " · " + App.esc(p.cat) + "</option>").join("") + "</select><span class='help'>Shows its photo, price and availability, with an Order button.</span></div>" +
      "<div class='form-grid' style='margin-top:14px'>" +
      "<div class='field span-2'><label for='sl-h'>Heading</label><input class='input' id='sl-h' name='heading' maxlength='120' value='" + App.esc(s.heading || "") + "'></div>" +
      "<div class='field span-2'><label for='sl-b'>Text</label><input class='input' id='sl-b' name='body' maxlength='300' value='" + App.esc(s.body || "") + "'></div>" +
      "<div class='field'><label for='sl-an'>Animation</label><select class='select' id='sl-an' name='animation'>" + opt(ANIM, s.animation) + "</select></div>" +
      "<div class='field'><label for='sl-du'>Seconds on screen</label><input class='input' id='sl-du' name='duration_seconds' type='number' min='3' max='20' value='" + s.duration_seconds + "'></div>" +
      "<div class='field'><label for='sl-tp'>Text position</label><select class='select' id='sl-tp' name='text_position'>" + opt([["LEFT", "Left"], ["CENTER", "Center"], ["RIGHT", "Right"]], s.text_position) + "</select></div>" +
      "<div class='field'><label for='sl-ov'>Shade over the photo</label><select class='select' id='sl-ov' name='overlay'>" + opt([["DARK", "Dark (white text)"], ["LIGHT", "Light (dark text)"], ["NONE", "None"]], s.overlay) + "</select></div>" +
      "</div>" +
      "<div class='field' style='margin-top:14px'><span class='label'>Buttons <span class='faint'>(up to 3)</span></span><div data-buttons>" + s.buttons.map(btnRow).join("") + "</div>" +
      "<button type='button' class='btn btn-sm btn-ghost' data-b-add>" + App.icon("plus") + "Add a button</button></div>" +
      "<label class='check' style='margin-top:12px'><input type='checkbox' name='is_visible' data-single" + (Number(s.is_visible) ? " checked" : "") + "><span>Show this slide</span></label>" +
      "<p class='form-error'></p>";
    const dlg = App.dialog({ title: isNew ? "Add a slide" : "Edit slide", wide: true, body, autofocus: false,
      actions: [isNew ? "" : "<button type='button' class='btn btn-ghost' data-remove style='margin-right:auto'>" + App.icon("trash") + "Remove slide</button>",
        "<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (isNew ? "Add slide" : "Save slide") + "</button>"].filter(Boolean) });
    const f = dlg.form;
    const sync = () => { const t = (f.querySelector("[name=slide_type]:checked") || {}).value; f.querySelectorAll("[data-for]").forEach((x) => { x.hidden = x.dataset.for !== t; }); };
    f.querySelectorAll("[name=slide_type]").forEach((r) => r.addEventListener("change", sync));
    sync();
    const btns = f.querySelector("[data-buttons]");
    f.querySelector("[data-b-add]").onclick = () => { if (btns.children.length < 3) btns.insertAdjacentHTML("beforeend", btnRow(null)); };
    btns.addEventListener("click", async (ev) => {
      const x = ev.target.closest("[data-b-x]");
      if (!x) return;
      const row = x.closest(".btn-row");
      const label = row.querySelector("[data-b-label]").value.trim();
      if (!(await App.confirm({ title: "Are you sure you want to delete " + (label ? "the " + label + " button" : "this button") + "?", text: "It's taken off the slide when you save.", confirm: "Delete button", danger: true }))) return;
      row.remove();
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    const rm = dlg.foot.querySelector("[data-remove]");
    if (rm) rm.onclick = async () => {
      dlg.close();
      if (!(await App.confirm({ title: "Are you sure you want to delete this slide?", text: "It leaves the carousel. The database keeps it as inactive.", confirm: "Delete slide", danger: true }))) return;
      try { await api({ action: "archive_slide", id: s.slide_id, archive: 1 }); reloadKeep("The slide was removed.", carouselSec); } catch (ex) { App.fail(ex); }
    };
    f.onsubmit = (ev) => {
      ev.preventDefault();
      const d = App.formData(f);
      d.media_path = d.slide_type === "VIDEO" ? d.media_path_vid : (d.slide_type === "IMAGE" ? d.media_path_img : "");
      d.buttons = Array.from(btns.querySelectorAll(".btn-row")).map((r) => ({ label: r.querySelector("[data-b-label]").value, link_url: r.querySelector("[data-b-link]").value, button_style: r.querySelector("[data-b-style]").value }));
      App.busy(f.querySelector("[type=submit]"), async () => {
        try { await api(Object.assign({ action: "save_slide", slide_id: s.slide_id }, d)); reloadKeep(isNew ? "Slide added." : "Slide saved.", carouselSec); }
        catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  }

  // ---------- featured ----------
  function featureDialog(item, sec) {
    const dlg = App.dialog({
      title: item.name, autofocus: true,
      body: "<div class='field'><label for='ft-tag'>Tagline <span class='faint'>(a ribbon on the photo)</span></label><input class='input' id='ft-tag' name='tagline' maxlength='120' value='" + App.esc(item.tagline || "") + "' placeholder='e.g. Fresh at 7 AM'></div>" +
        "<div style='margin-top:14px'>" + mediaHtml("image", item.custom || "", "image", "Featured photo (leave empty to use the menu photo)") + "</div><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>Save</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (ev) => {
      ev.preventDefault();
      const d = App.formData(dlg.form);
      App.busy(dlg.form.querySelector("[type=submit]"), async () => {
        try { await api({ action: "feature_update", product_id: item.product_id, tagline: d.tagline, image: d.image }); reloadKeep(item.name + " saved.", sec); }
        catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  }

  // ---------- events ----------
  const localDT = (s) => (s ? s.replace(" ", "T").slice(0, 16) : "");
  function eventDialog(ev, sec) {
    const isNew = !ev;
    ev = ev || { event_id: 0, title: "", description: "", image_path: "", starts_at: "", ends_at: "", venue: "", button_label: "", button_link: "", is_visible: 1 };
    const dlg = App.dialog({
      title: isNew ? "Add an event" : "Edit " + ev.title, wide: true, autofocus: isNew,
      body: "<div class='form-grid'>" +
        "<div class='field span-2'><label for='ev-t'>Event</label><input class='input' id='ev-t' name='title' maxlength='120' required value='" + App.esc(ev.title) + "' placeholder='Latte art workshop'></div>" +
        "<div class='field'><label for='ev-s'>Starts</label><input class='input' id='ev-s' name='starts_at' type='datetime-local' required value='" + localDT(ev.starts_at) + "'></div>" +
        "<div class='field'><label for='ev-e'>Ends <span class='faint'>(optional)</span></label><input class='input' id='ev-e' name='ends_at' type='datetime-local' value='" + localDT(ev.ends_at) + "'></div>" +
        "<div class='field span-2'><label for='ev-v'>Where</label><input class='input' id='ev-v' name='venue' maxlength='120' value='" + App.esc(ev.venue || "") + "' placeholder='Passion café, 2nd floor'></div>" +
        "<div class='field span-2'><label for='ev-d'>About the event</label><textarea class='textarea' id='ev-d' name='description' rows='3' maxlength='1000'>" + App.esc(ev.description || "") + "</textarea></div>" +
        "<div class='field'><label for='ev-bl'>Button label <span class='faint'>(optional)</span></label><input class='input' id='ev-bl' name='button_label' maxlength='40' value='" + App.esc(ev.button_label || "") + "' placeholder='Reserve a seat'></div>" +
        "<div class='field'><label for='ev-bk'>Button link</label><input class='input' id='ev-bk' name='button_link' list='link-targets' maxlength='255' value='" + App.esc(ev.button_link || "") + "' placeholder='https://… or #visit'></div>" +
        "</div><div style='margin-top:14px'>" + mediaHtml("image_path", ev.image_path || "", "image", "Photo or poster") + "</div>" +
        "<label class='check' style='margin-top:12px'><input type='checkbox' name='is_visible' data-single" + (Number(ev.is_visible) ? " checked" : "") + "><span>Show on the home page</span></label><p class='form-error'></p>",
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (isNew ? "Add event" : "Save event") + "</button>"],
    });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e2) => {
      e2.preventDefault();
      const d = App.formData(dlg.form);
      App.busy(dlg.form.querySelector("[type=submit]"), async () => {
        try { await api(Object.assign({ action: "save_event", event_id: ev.event_id }, d)); reloadKeep(isNew ? "Event added." : "Event saved.", sec); }
        catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  }

  // ---------- list clicks ----------
  document.addEventListener("click", async (e) => {
    const t = e.target.closest("[data-slide-new], [data-slide-edit], [data-slide-delete], [data-slide-move], [data-feat-add], [data-feat-edit], [data-feat-remove], [data-feat-move], [data-event-new], [data-event-edit], [data-event-archive], [data-photo-move], [data-photo-archive]");
    if (!t) return;
    const sec = secId(t);
    try {
      if (t.matches("[data-slide-new]")) slideDialog(null, sec);
      else if (t.dataset.slideEdit) slideDialog(P.slides.find((s) => s.slide_id === Number(t.dataset.slideEdit)), sec);
      else if (t.dataset.slideDelete) {
        if (!(await App.confirm({ title: "Are you sure you want to delete this slide?", text: "It leaves the carousel. The database keeps it as inactive.", confirm: "Delete slide", danger: true }))) return;
        await api({ action: "archive_slide", id: Number(t.dataset.slideDelete), archive: 1 }); reloadKeep("The slide was removed.", sec);
      } else if (t.dataset.slideMove) { await api({ action: "move_slide", id: Number(t.dataset.slideMove), dir: Number(t.dataset.dir) }); reloadKeep("", sec); }
      else if (t.matches("[data-feat-add]")) {
        const sel = secOf(t).querySelector("[data-feat-pick]");
        if (!sel.value) { App.toast("Choose a product to feature.", "error"); return; }
        await api({ action: "feature_add", product_id: Number(sel.value) }); reloadKeep(sel.selectedOptions[0].textContent.split(" · ")[0] + " is featured.", sec);
      } else if (t.dataset.featEdit) featureDialog(P.featured.find((f) => f.product_id === Number(t.dataset.featEdit)), sec);
      else if (t.dataset.featRemove) {
        if (!(await App.confirm({ title: "Are you sure you want to remove " + t.dataset.name + " from the featured list?", text: "It stays on the menu. Its tagline and photo are kept if you feature it again.", confirm: "Stop featuring" }))) return;
        await api({ action: "feature_remove", product_id: Number(t.dataset.featRemove) }); reloadKeep(t.dataset.name + " is no longer featured.", sec);
      } else if (t.dataset.featMove) { await api({ action: "move_feature", id: Number(t.dataset.featMove), dir: Number(t.dataset.dir) }); reloadKeep("", sec); }
      else if (t.matches("[data-event-new]")) eventDialog(null, sec);
      else if (t.dataset.eventEdit) eventDialog(P.events.find((x) => x.event_id === Number(t.dataset.eventEdit)), sec);
      else if (t.dataset.eventArchive) {
        if (!(await App.confirm({ title: "Are you sure you want to delete the event " + t.dataset.name + "?", text: "It leaves the home page. The database keeps it as inactive.", confirm: "Delete event", danger: true }))) return;
        await api({ action: "archive_event", id: Number(t.dataset.eventArchive) }); reloadKeep(t.dataset.name + " was deleted.", sec);
      } else if (t.dataset.photoMove) { await api({ action: "move_photo", id: Number(t.dataset.photoMove), dir: Number(t.dataset.dir) }); reloadKeep("", sec); }
      else if (t.dataset.photoArchive) {
        if (!(await App.confirm({ title: "Are you sure you want to delete this photo from the gallery?", text: "It leaves the gallery. The file stays on the site, so you can add it again.", confirm: "Delete photo", danger: true }))) return;
        await api({ action: "archive_photo", id: Number(t.dataset.photoArchive) }); reloadKeep("Photo removed from the gallery.", sec);
      }
    } catch (ex) { App.fail(ex); }
  });
  document.querySelectorAll("[data-photo-form]").forEach((f) => f.addEventListener("submit", (e) => {
    e.preventDefault();
    const d = App.formData(f);
    if (!d.path) { App.toast("Upload or choose a photo first.", "error"); return; }
    App.busy(f.querySelector("[type=submit]"), async () => {
      try { await api({ action: "add_photo", path: d.path, caption: d.caption }); reloadKeep("Photo added to the gallery.", secId(f)); }
      catch (ex) { App.fail(ex); }
    });
  }));

  // ---------- preview ----------
  // the page is drawn at a real device width and scaled down to fit the pane
  const stage = document.querySelector(".preview-stage");
  const frame = document.querySelector("[data-preview]");
  const note = document.querySelector("[data-pv-note]");
  const WIDTHS = { "": ["Desktop", 1366], "w-tablet": ["Tablet", 820], "w-phone": ["Phone", 390] };
  let mode = "";
  function fit() {
    if (!stage || !frame || !stage.clientWidth) return;
    const [label, w] = WIDTHS[mode];
    const scale = Math.min(1, stage.clientWidth / w);
    frame.style.width = w + "px";
    frame.style.height = Math.round(stage.clientHeight / scale) + "px";
    frame.style.transform = "scale(" + scale + ")";
    frame.style.marginLeft = Math.max(0, Math.round((stage.clientWidth - w * scale) / 2)) + "px";
    if (note) note.textContent = label + " · " + w + " px wide" + (scale < 1 ? ", shown at " + Math.round(scale * 100) + "%" : "");
  }
  document.querySelectorAll("input[name=pv]").forEach((r) => r.addEventListener("change", () => { mode = r.value; fit(); }));
  window.addEventListener("resize", fit);
  fit();
  const reloadBtn = document.querySelector("[data-pv-reload]");
  if (reloadBtn) reloadBtn.addEventListener("click", () => { try { frame.contentWindow.location.reload(); } catch (e) { frame.src = frame.src; } });
})();
