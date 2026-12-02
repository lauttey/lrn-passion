/* ==========================================================================
   Admin users: add a Staff or Admin account, edit an account (roles stack:
   Customer + Staff + Admin), scholar details for staff, delete (soft).
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const STATUS = [["IN_TRAINING", "In training"], ["ON_LEAVE", "On leave"], ["GRADUATED", "Graduated"], ["DROPPED", "Dropped"]];
  const makePassword = () => {
    const words = ["Croissant", "Latte", "Brioche", "Mocha", "Eclair", "Baguette", "Praline", "Danish"];
    return words[Math.floor(Math.random() * words.length)] + "-" + (100 + Math.floor(Math.random() * 900)) + "-" + "Passion".slice(0, 3 + Math.floor(Math.random() * 4));
  };

  function userDialog(u) {
    const isNew = !u;
    u = u || { user_id: 0, first_name: "", last_name: "", email: "", contact_number: "", account_status: "ACTIVE", roles: ["STAFF"], scholar: null };
    const has = (r) => u.roles.includes(r);
    const s = u.scholar || {};
    const firstBatch = P.batches.find((b) => b.status === "ONGOING") || P.batches[0] || {};
    const body =
      "<div class='form-grid'>" +
      "<div class='field'><label for='u-first'>First name</label><input class='input' id='u-first' name='first_name' maxlength='50' required data-check='name' data-label='first name' value='" + App.esc(u.first_name) + "'></div>" +
      "<div class='field'><label for='u-last'>Last name</label><input class='input' id='u-last' name='last_name' maxlength='50' required data-check='name' data-label='last name' value='" + App.esc(u.last_name) + "'></div>" +
      "<div class='field'><label for='u-email'>E-mail</label><input class='input' id='u-email' name='email' type='email' maxlength='150' required data-check='email' value='" + App.esc(u.email) + "'></div>" +
      "<div class='field'><label for='u-phone'>Mobile</label><input class='input' id='u-phone' name='contact_number' type='tel' maxlength='20' data-check='mobile' data-required inputmode='tel' value='" + App.esc(u.contact_number || "") + "' placeholder='0917 555 0100'></div>" +
      "</div>" +
      "<h3 class='pe-h'>Roles <small>One account can hold more than one role</small></h3><div class='role-boxes'>" +
      "<label class='role-box check'><input type='checkbox' name='roles' value='STAFF'" + (has("STAFF") ? " checked" : "") + "><span><strong>Staff</strong><small>Orders board, POS, inventory and the café schedule</small></span></label>" +
      "<label class='role-box check'><input type='checkbox' name='roles' value='ADMIN'" + (has("ADMIN") ? " checked" : "") + (u.user_id === P.me ? " disabled" : "") + "><span><strong>Admin</strong><small>Trainers: schedule and grades, home page, menu, users, settings</small></span></label>" +
      "</div>" +
      (u.user_id === P.me && has("ADMIN") ? "<input type='hidden' name='roles' value='ADMIN'><p class='help'>You can't remove your own Admin role.</p>" : "") +
      (has("CUSTOMER") ? "<p class='help' style='margin-top:6px'>Also a customer: they signed up to order online, and that stays.</p>" : "") +
      "<div data-scholar-wrap><label class='check' style='margin-top:14px'><input type='checkbox' name='is_scholar' data-single" + (u.scholar ? " checked" : "") + "><span>This staff member is a scholar in training</span></label>" +
      "<div class='scholar-fields form-grid' data-scholar style='margin-top:10px'>" +
      "<div class='field'><label for='u-batch'>Batch</label><select class='select' id='u-batch' name='batch_id'>" + P.batches.map((b) => "<option value='" + b.id + "' data-start='" + b.start + "' data-end='" + b.end + "'" + ((s.batch_id || firstBatch.id) === b.id ? " selected" : "") + ">" + App.esc(b.name) + "</option>").join("") + "</select></div>" +
      "<div class='field'><label for='u-sno'>Scholar ID</label><input class='input' id='u-sno' name='scholar_no' maxlength='30' data-check='scholar' data-required value='" + App.esc(s.scholar_no || "") + "' placeholder='SCH-2026B-011'></div>" +
      "<div class='field'><label for='u-ts'>Training starts</label><input class='input' id='u-ts' name='training_start' type='date' value='" + App.esc(s.training_start || firstBatch.start || "") + "'></div>" +
      "<div class='field'><label for='u-te'>Training ends</label><input class='input' id='u-te' name='training_end' type='date' value='" + App.esc(s.training_end || firstBatch.end || "") + "'></div>" +
      "<div class='field'><label for='u-tst'>Training status</label><select class='select' id='u-tst' name='training_status'>" + STATUS.map(([v, l]) => "<option value='" + v + "'" + ((s.training_status || "IN_TRAINING") === v ? " selected" : "") + ">" + l + "</option>").join("") + "</select></div>" +
      "<div class='field span-2'><label for='u-rem'>Trainer notes <span class='faint'>(the scholar sees these)</span></label><textarea class='textarea' id='u-rem' name='scholar_remarks' rows='2' maxlength='500'>" + App.esc(s.remarks || "") + "</textarea></div>" +
      "</div></div>" +
      "<h3 class='pe-h'>Sign-in</h3><div class='form-grid'>" +
      "<div class='field'><label for='u-pw'>" + (isNew ? "Temporary password" : "New password <span class='faint'>(leave empty to keep)</span>") + "</label><div class='row'><input class='input' id='u-pw' name='password' type='text' autocomplete='new-password' minlength='8' " + (isNew ? "required" : "") + "><button type='button' class='btn btn-sm' data-gen>Generate</button></div><span class='help'>At least 8 characters with a letter and a number. Share it privately.</span></div>" +
      "<div class='field'><label for='u-st'>Account</label><select class='select' id='u-st' name='account_status'" + (u.user_id === P.me ? " disabled" : "") + ">" + [["ACTIVE", "Active, can sign in"], ["INACTIVE", "Inactive"], ["SUSPENDED", "Suspended"]].map(([v, l]) => "<option value='" + v + "'" + (u.account_status === v ? " selected" : "") + ">" + l + "</option>").join("") + "</select></div>" +
      "</div><p class='form-error'></p>";
    const dlg = App.dialog({ title: isNew ? "Add a staff or admin account" : "Edit " + u.first_name + " " + u.last_name, wide: true, body, autofocus: isNew,
      actions: ["<button type='button' class='btn' data-x>Cancel</button>", "<button type='submit' class='btn btn-primary'>" + (isNew ? "Create account" : "Save changes") + "</button>"] });
    const f = dlg.form;
    const staffBox = f.querySelector("[name=roles][value=STAFF]");
    const scholarOn = f.querySelector("[name=is_scholar]");
    const sync = () => {
      f.querySelector("[data-scholar-wrap]").hidden = !staffBox.checked;
      f.querySelector("[data-scholar]").hidden = !scholarOn.checked;
    };
    staffBox.addEventListener("change", sync);
    scholarOn.addEventListener("change", sync);
    sync();
    f.querySelector("[name=batch_id]").addEventListener("change", (e) => {
      const o = e.target.selectedOptions[0];
      f.querySelector("[name=training_start]").value = o.dataset.start;
      f.querySelector("[name=training_end]").value = o.dataset.end;
    });
    f.querySelector("[data-gen]").addEventListener("click", () => { f.querySelector("[name=password]").value = makePassword(); });
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    f.onsubmit = (e) => {
      e.preventDefault();
      const d = App.formData(f);
      d.roles = d.roles || [];
      if (u.user_id === P.me) d.account_status = "ACTIVE";
      App.busy(f.querySelector("[type=submit]"), async () => {
        try {
          await App.api("api/users.php", Object.assign({ action: "save", user_id: u.user_id }, d));
          App.reloadWith(isNew ? "Created the account of " + d.first_name + " " + d.last_name + "." : "Saved " + d.first_name + " " + d.last_name + ".");
        } catch (ex) { dlg.body.querySelector(".form-error").textContent = ex.message; }
      });
    };
  }

  document.addEventListener("click", async (e) => {
    if (e.target.closest("[data-new-user]")) { userDialog(null); return; }
    const ed = e.target.closest("[data-edit-user]");
    if (ed) { userDialog(P.users[ed.dataset.editUser]); return; }
    const ar = e.target.closest("[data-archive-user]");
    if (ar) {
      const archive = ar.dataset.archive === "1";
      if (archive && !(await App.confirm({ title: "Are you sure you want to delete " + ar.dataset.name + "'s account?", text: "They can't sign in and disappear from the lists. Their orders, grades and history stay, and the database keeps the account as inactive. The e-mail can be used again for a new account.", confirm: "Delete account", danger: true }))) return;
      try { await App.api("api/users.php", { action: "archive", user_id: Number(ar.dataset.archiveUser), archive: archive ? 1 : 0 }); App.reloadWith("Deleted " + ar.dataset.name + "'s account."); }
      catch (ex) { App.fail(ex); }
    }
  });
})();
