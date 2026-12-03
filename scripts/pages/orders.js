/* My orders: rate, cancel, pay again, and keep ongoing orders up to date. */
(function () {
  "use strict";
  const P = window.PAGE || {};

  function rate(id, number) {
    let stars = 0;
    const dlg = App.dialog({
      title: "Rate " + number,
      body: "<p class='muted'>How was it? Your rating helps the scholars in training.</p>" +
        "<div class='rate-stars' role='radiogroup' aria-label='Stars'>" + [1, 2, 3, 4, 5].map((n) =>
          "<button type='button' class='rate-star' data-star='" + n + "' role='radio' aria-checked='false' aria-label='" + n + " star" + (n > 1 ? "s" : "") + "'>★</button>").join("") + "</div>" +
        "<div class='field' style='margin-top:14px'><label for='rate-c'>Comment <span class='faint'>(optional)</span></label><textarea class='textarea' id='rate-c' rows='3' maxlength='500' placeholder='What did you like? What could be better?'></textarea></div>" +
        "<label class='check' style='margin-top:12px'><input type='checkbox' id='rate-home' checked><span>Show my first name and comment in the Reviews on the Passion home page</span></label>" +
        "<p class='form-error' style='margin-top:10px'></p>",
      autofocus: false,
      actions: ["<button type='button' class='btn' data-x>Not now</button>", "<button type='submit' class='btn btn-primary'>Send rating</button>"],
    });
    const paint = () => dlg.body.querySelectorAll(".rate-star").forEach((b) => {
      const on = Number(b.dataset.star) <= stars;
      b.classList.toggle("on", on);
      b.setAttribute("aria-checked", Number(b.dataset.star) === stars ? "true" : "false");
    });
    dlg.body.querySelectorAll(".rate-star").forEach((b) => b.addEventListener("click", () => { stars = Number(b.dataset.star); paint(); }));
    dlg.foot.querySelector("[data-x]").onclick = dlg.close;
    dlg.form.onsubmit = (e) => {
      e.preventDefault();
      if (!stars) { dlg.body.querySelector(".form-error").textContent = "Choose from 1 to 5 stars."; return; }
      App.busy(dlg.form.querySelector("[type=submit]"), async () => {
        try {
          await App.api("api/orders.php", { action: "rate", order_id: id, rating: stars, comment: dlg.body.querySelector("#rate-c").value, show_on_home: dlg.body.querySelector("#rate-home").checked ? 1 : 0 });
          App.reloadWith("Thanks for rating " + number + "!");
        } catch (err) { dlg.body.querySelector(".form-error").textContent = err.message; }
      });
    };
  }

  document.addEventListener("click", async (e) => {
    const again = e.target.closest("[data-reorder]");
    if (again) { e.preventDefault(); e.stopPropagation(); location.href = again.dataset.reorder; return; }
    const r = e.target.closest("[data-rate]");
    if (r) { e.preventDefault(); e.stopPropagation(); rate(Number(r.dataset.rate), r.dataset.number); return; }
    const c = e.target.closest("[data-cancel]");
    if (c) {
      const ok = await App.confirm({ title: "Cancel " + c.dataset.number + "?", text: "The scholars haven't started yet. If you paid online, the payment is refunded.", confirm: "Cancel order", danger: true });
      if (!ok) return;
      try { await App.api("api/orders.php", { action: "cancel", order_id: Number(c.dataset.cancel), reason: "Cancelled by the customer" }); App.reloadWith("Order cancelled."); }
      catch (err) { App.fail(err); }
      return;
    }
    const p = e.target.closest("[data-retry-pay]");
    if (p) {
      try { const res = await App.api("api/orders.php", { action: "retry_payment", order_id: Number(p.dataset.retryPay) }); location.href = res.checkout_url; }
      catch (err) { App.fail(err); }
    }
  });

  // order page: reload when the status changes; keep the chat button's unread count fresh
  if (P.order) {
    const watch = async () => {
      if (!document.hidden && !document.querySelector(".chat-dialog[open]")) {
        try {
          const r = await App.api("api/chat.php", { action: "status", order_id: P.order.id });
          if (r.status_code && r.status_code !== P.order.status) { App.reloadWith("Your order is now: " + r.status + "."); return; }
          document.querySelectorAll("[data-chat-open='" + P.order.id + "'] [data-chat-count]").forEach((c) => { c.textContent = r.unread; c.hidden = !r.unread; });
        } catch (err) { /* try again later */ }
      }
      setTimeout(watch, 12000);
    };
    setTimeout(watch, 12000);
    document.querySelectorAll("[data-chat]").forEach((ch) => ch.addEventListener("chat:status", (e) => {
      if (e.detail.status_code && e.detail.status_code !== P.order.status) App.reloadWith("Your order is now: " + e.detail.status + ".");
    }));
  }

  // list: refresh the ongoing cards every 25 s
  const root = document.querySelector("[data-live-orders]");
  if (root) {
    setInterval(async () => {
      if (document.hidden) return;
      try {
        const html = await (await fetch(location.href, { credentials: "same-origin" })).text();
        const fresh = new DOMParser().parseFromString(html, "text/html").querySelector("[data-orders-root]");
        if (fresh && fresh.innerHTML !== root.innerHTML) root.innerHTML = fresh.innerHTML;
      } catch (err) { /* try again later */ }
    }, 25000);
  }

  // Past orders: "Show N older orders" reveals the rest
  document.addEventListener("click", (e) => {
    const b = e.target.closest("[data-show-past]");
    if (!b) return;
    const more = document.querySelector("[data-past-more]");
    if (more) more.hidden = false;
    b.parentNode.remove();
  });
})();
