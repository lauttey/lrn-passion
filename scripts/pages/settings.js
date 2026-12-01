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
  window.addEventListener("beforeunload", (e) => { if (form.classList.contains("is-dirty")) { e.preventDefault(); e.returnValue = ""; } });
  form.addEventListener("submit", () => form.classList.remove("is-dirty"), true);
})();
