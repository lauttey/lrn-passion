/* ==========================================================================
   Order pop-up (staff board and order history). Clicking a [data-open] card opens #order-pop
   and loads the order from the page itself (?popup=<id>).
   OrderPopup.open(id, opener) · .close() · .refresh() · .id() · onChange(fn(id)) is called on open/close.
   ========================================================================== */
(function () {
  "use strict";
  const P = window.PAGE || {};
  const dlg = document.getElementById("order-pop");
  if (!dlg) return;
  const title = dlg.querySelector("#order-pop-title");
  const body = dlg.querySelector("[data-pop-body]");
  let openId = 0;
  let opener = null;
  const listeners = [];
  const changed = () => listeners.forEach((fn) => fn(openId));

  async function load(id) {
    let res;
    try { res = await fetch(P.self + "?popup=" + id, { credentials: "same-origin", headers: { Accept: "application/json" } }); }
    catch (e) { throw new Error("Can't reach the server. Check that XAMPP's Apache is running."); }
    const data = await res.json().catch(() => null);
    if (!data || !data.ok) throw new Error((data && data.error) || "Your session ended. Sign in again.");
    return data;
  }
  // keep ?id= in the address so a reload reopens the order (other filters in the address stay)
  const setUrl = (id) => {
    try {
      const q = new URLSearchParams(location.search);
      if (id) q.set("id", id); else q.delete("id");
      const s = q.toString();
      history.replaceState(null, "", P.self + (s ? "?" + s : ""));
    } catch (e) { /* ignore */ }
  };

  async function open(id, from) {
    openId = Number(id);
    opener = from || null;
    title.textContent = "Loading…";
    body.innerHTML = "<div class='pop-skeleton' aria-busy='true' aria-label='Loading the order'>" +
      "<span class='skeleton' style='height:22px;width:45%'></span><span class='skeleton' style='height:14px;width:70%'></span>" +
      "<span class='skeleton' style='height:64px'></span><span class='skeleton' style='height:64px'></span><span class='skeleton' style='height:40px;width:60%'></span></div>";
    if (!dlg.open) dlg.showModal();
    setUrl(openId);
    changed();
    try {
      const d = await load(openId);
      if (Number(id) !== openId) return;
      title.textContent = d.number;
      body.innerHTML = d.html;
      title.focus();
    } catch (e) {
      body.innerHTML = "<p class='form-error'>" + App.esc(e.message) + "</p>";
    }
  }
  async function refresh() {
    if (!openId) return;
    const id = openId;
    try {
      const d = await load(id);
      if (id === openId) body.innerHTML = d.html;
    } catch (e) { /* keep what is shown */ }
  }
  function close() { if (dlg.open) dlg.close(); }

  dlg.addEventListener("close", () => {
    openId = 0;
    setUrl(0);
    changed();
    if (opener && document.body.contains(opener)) opener.focus();
  });
  dlg.addEventListener("click", (e) => { if (e.target === dlg) close(); });   // click on the backdrop
  dlg.querySelector("[data-pop-close]").addEventListener("click", close);

  // cards: click or Enter opens; the chat button on a card opens the chat instead (scripts/chat.js)
  document.addEventListener("click", (e) => {
    if (e.target.closest("[data-chat-open], a, [data-advance], [data-cancel]")) return;
    const card = e.target.closest("[data-open]");
    if (!card || dlg.contains(card)) return;
    const dd = card.closest("details");
    if (dd) dd.removeAttribute("open");
    open(card.dataset.open, card);
  });
  document.addEventListener("keydown", (e) => {
    if ((e.key === "Enter" || e.key === " ") && e.target.matches && e.target.matches("[data-open][role=button]")) { e.preventDefault(); open(e.target.dataset.open, e.target); }
  });
  // closing a chat opened from the pop-up refreshes it (unread count)
  document.addEventListener("chat:closed", (e) => { if (openId && e.detail.orderId === openId) refresh(); });

  window.OrderPopup = { open, close, refresh, id: () => openId, onChange: (fn) => listeners.push(fn) };
  if (P.open) open(P.open);
})();
