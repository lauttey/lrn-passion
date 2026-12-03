/* ==========================================================================
   Order chat: loads the thread, sends messages and checks for new ones every few seconds
   while the page is visible. Chat.mount(sectionEl) returns { stop }.
   ========================================================================== */
(function () {
  "use strict";
  function dayLabel(iso) {
    const d = new Date(iso.replace(" ", "T"));
    const today = new Date();
    const y = new Date(); y.setDate(today.getDate() - 1);
    if (d.toDateString() === today.toDateString()) return "Today";
    if (d.toDateString() === y.toDateString()) return "Yesterday";
    return d.toLocaleDateString("en-PH", { month: "short", day: "numeric" });
  }
  function timeOf(iso) {
    return new Date(iso.replace(" ", "T")).toLocaleTimeString("en-PH", { hour: "numeric", minute: "2-digit" });
  }

  function mount(root) {
    const orderId = Number(root.dataset.chat);
    const me = Number(root.dataset.me);
    const mySide = root.dataset.side;
    const log = root.querySelector("[data-chat-log]");
    const form = root.querySelector("[data-chat-form]");
    let last = 0;
    let lastDay = "";
    let timer = null;
    let stopped = false;
    let first = true;

    const add = (msgs) => {
      if (first) { log.innerHTML = ""; first = false; }
      if (!msgs.length && !log.children.length) {
        log.innerHTML = "<p class='chat-empty'>" + (mySide === "CUSTOMER" ? "Questions about this order? Message the Passion staff here: a real person from the café answers." : "No messages yet. Write to the customer about this order.") + "</p>";
        return;
      }
      const empty = log.querySelector(".chat-empty");
      if (empty && msgs.length) empty.remove();
      const atBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 60;
      msgs.forEach((m) => {
        if (m.id <= last) return;
        last = m.id;
        const day = dayLabel(m.at);
        if (day !== lastDay) { lastDay = day; log.insertAdjacentHTML("beforeend", "<span class='chat-day'>" + day + "</span>"); }
        const mine = m.sender_id === me;
        const name = mine ? "You" : (m.side === "STAFF" ? m.name + " · Passion" : m.name);
        log.insertAdjacentHTML("beforeend", "<div class='msg " + (mine ? "me" : "them") + (m.side === "STAFF" ? " staff-side" : "") + "'><span class='msg-meta'>" +
          App.esc(name) + " · " + timeOf(m.at) + "</span><div class='msg-body'>" + App.esc(m.body) + "</div></div>");
      });
      if (atBottom || msgs.some((m) => m.sender_id === me)) log.scrollTop = log.scrollHeight;
    };

    const poll = async (markRead) => {
      if (stopped) return;
      try {
        const r = await App.api("api/chat.php", { action: "list", order_id: orderId, after: last, mark_read: markRead ? 1 : (document.hidden ? 0 : 1) });
        add(r.messages);
        root.dispatchEvent(new CustomEvent("chat:status", { detail: r }));
      } catch (e) { /* keep quiet; try again next round */ }
      clearTimeout(timer);
      timer = setTimeout(() => poll(false), document.hidden ? 15000 : 5000);
    };

    if (form) {
      const ta = form.querySelector("textarea");
      ta.addEventListener("keydown", (e) => { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); } });
      ta.addEventListener("input", () => { ta.style.height = "auto"; ta.style.height = Math.min(120, ta.scrollHeight) + "px"; });
      form.addEventListener("submit", async (e) => {
        e.preventDefault();
        const body = ta.value.trim();
        if (!body) return;
        const btn = form.querySelector("button");
        btn.disabled = true;
        try {
          const r = await App.api("api/chat.php", { action: "send", order_id: orderId, body, after: last });
          ta.value = ""; ta.style.height = "";
          add(r.messages);
        } catch (err) { App.fail(err); }
        finally { btn.disabled = false; ta.focus(); }
      });
    }
    poll(true);
    return { stop: () => { stopped = true; clearTimeout(timer); } };
  }
  /**
   * The chat of one order in a pop-up, opened from a [data-chat-open] button (My orders, the staff board,
   * order history). data-side="STAFF" opens the café's side, data-with names the customer.
   * Closing it stops checking for messages and clears the button's unread count.
   */
  function openPopup(btn) {
    const id = Number(btn.dataset.chatOpen);
    const closed = !!btn.dataset.chatClosed;
    const staff = btn.dataset.side === "STAFF";
    const head = staff ? "Chat with " + (btn.dataset.with || "the customer") : "Chat with Passion Staff";
    const sub = staff ? "everyone on staff sees this thread" : "real people: the scholars on duty reply here";
    const dlg = document.createElement("dialog");
    dlg.className = "dialog chat-dialog";
    dlg.setAttribute("aria-label", "Chat about " + btn.dataset.number);
    dlg.innerHTML = "<section class='chat' data-chat='" + id + "' data-me='" + (window.APP.user || 0) + "' data-side='" + (staff ? "STAFF" : "CUSTOMER") + "' data-manual='1'>" +
      "<div class='chat-head'><span class='avatar'>" + App.icon("chat") + "</span><div><h2>" + App.esc(head) + "</h2><p>" + App.esc(btn.dataset.number) + " · " + sub + "</p></div>" +
      "<button type='button' class='icon-btn chat-x' data-chat-x aria-label='Close the chat'>" + App.icon("x") + "</button></div>" +
      "<div class='chat-log' data-chat-log aria-live='polite'><p class='chat-empty'>Loading messages…</p></div>" +
      (closed ? "<p class='chat-closed'>This chat is closed. You can still read the messages.</p>"
        : "<form class='chat-form' data-chat-form><label class='visually-hidden' for='chat-pop-in'>Message</label>" +
          "<textarea class='textarea' id='chat-pop-in' rows='1' maxlength='1000' placeholder='Type a message' required></textarea>" +
          "<button class='btn btn-primary' type='submit' aria-label='Send'>" + App.icon("send") + "</button></form>") +
      "</section>";
    document.body.appendChild(dlg);
    const api = mount(dlg.querySelector("[data-chat]"));
    dlg.addEventListener("close", () => {
      api.stop();
      dlg.remove();
      document.querySelectorAll("[data-chat-open='" + id + "'] [data-chat-count]").forEach((c) => { c.hidden = true; c.textContent = "0"; });
      if (document.body.contains(btn)) btn.focus();
      document.dispatchEvent(new CustomEvent("chat:closed", { detail: { orderId: id } }));
    });
    dlg.addEventListener("click", (e) => { if (e.target === dlg) dlg.close(); });   // click on the backdrop
    dlg.querySelector("[data-chat-x]").addEventListener("click", () => dlg.close());
    dlg.showModal();
    const ta = dlg.querySelector("textarea");
    if (ta && window.matchMedia("(pointer: fine)").matches) ta.focus();
    return dlg;
  }

  window.Chat = { mount, openPopup };
  document.querySelectorAll("[data-chat]").forEach((el) => { if (!el.dataset.manual) mount(el); });
  document.addEventListener("click", (e) => {
    const b = e.target.closest("[data-chat-open]");
    if (!b) return;
    e.preventDefault();
    e.stopPropagation();
    openPopup(b);
  });
  // a link like orders.php?id=12#chat opens the chat straight away
  if (location.hash === "#chat") {
    const b = document.querySelector("[data-chat-open]");
    if (b) openPopup(b);
  }
})();
