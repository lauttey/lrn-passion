/* AI assistant chat bubble (components/assistant.php → api/assistant.php).
   The conversation is never saved on the server or in the database: it lives in this browser tab only
   (sessionStorage) and is gone when the tab is closed, on sign in / sign out, or with Start over. */
(function () {
  const root = document.querySelector("[data-ai]");
  if (!root || !window.App) return;
  const panel = root.querySelector(".ai-panel");
  const log = root.querySelector("[data-ai-log]");
  const form = root.querySelector("[data-ai-form]");
  const input = root.querySelector(".ai-input");
  const send = root.querySelector(".ai-send");
  const chips = root.querySelector("[data-ai-chips]");
  const greeting = log.innerHTML;
  const KEY = "passion.ai." + (root.dataset.user || "0");
  let history = [];
  let busy = false;

  try {
    // only this tab, only this account: a chat from before signing in or out is dropped
    Object.keys(sessionStorage).forEach((k) => { if (k.indexOf("passion.ai.") === 0 && k !== KEY) sessionStorage.removeItem(k); });
    history = JSON.parse(sessionStorage.getItem(KEY) || "[]") || [];
  } catch (e) { history = []; }
  const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(history.slice(-20))); } catch (e) { /* private mode */ } };

  /** Plain text → safe HTML: paragraphs, "- " lists, **bold**, links to this site's pages. */
  function format(text) {
    const link = (href, text) => "<a href='" + href + "'" + (href.indexOf(location.origin) === 0 ? "" : " target='_blank' rel='noopener'") + ">" + text + "</a>";
    const inline = (s) => {
      const links = [];
      // [text](https://…) first, then bare links; kept aside so the two don't overlap
      s = String(s).replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, (m, t, u) => { links.push(link(App.esc(u), App.esc(t))); return "\u0000" + (links.length - 1) + "\u0000"; })
        .replace(/https?:\/\/[^\s<>"')\]]+[^\s<>"')\].,:;!?]/g, (u) => { links.push(link(App.esc(u), App.esc(u))); return "\u0000" + (links.length - 1) + "\u0000"; });
      return App.esc(s)
        .replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>")
        .replace(/\u0000(\d+)\u0000/g, (m, i) => links[+i]);
    };
    const out = [];
    let list = null;
    String(text).split(/\n/).forEach((line) => {
      const m = line.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/);
      if (m) {
        if (!list) { list = []; out.push(list); }
        list.push("<li>" + inline(m[1]) + "</li>");
      } else {
        list = null;
        if (line.trim()) out.push("<p>" + inline(line.trim().replace(/^#+\s*/, "")) + "</p>");
      }
    });
    return out.map((x) => Array.isArray(x) ? "<ul>" + x.join("") + "</ul>" : x).join("");
  }

  function add(role, text, extra) {
    const el = document.createElement("div");
    el.className = "ai-msg " + (role === "user" ? "is-user" : role === "error" ? "is-error" : "is-bot");
    if (role === "user" || role === "error") el.textContent = text; else el.innerHTML = format(text);
    if (extra) el.appendChild(extra);
    log.appendChild(el);
    log.scrollTop = log.scrollHeight;
    return el;
  }

  function render() {
    log.innerHTML = greeting;
    history.forEach((m) => add(m.role, m.content));
    chips.hidden = history.length > 0;
  }

  function open(on) {
    root.classList.toggle("is-open", on);
    panel.hidden = !on;
    root.querySelectorAll("[data-ai-toggle]").forEach((b) => b.setAttribute("aria-expanded", String(on)));
    if (on) { log.scrollTop = log.scrollHeight; setTimeout(() => input.focus(), 50); }
    else root.querySelector(".ai-fab").focus();
  }

  async function ask(text) {
    text = text.trim();
    if (!text || busy) return;
    busy = true;
    send.disabled = true;
    chips.hidden = true;
    history.push({ role: "user", content: text });
    save();
    add("user", text);
    input.value = "";
    grow();
    const typing = add("bot", "");
    typing.innerHTML = "<span class='ai-typing' aria-label='Typing'><i></i><i></i><i></i></span>";
    try {
      const r = await App.api("api/assistant.php", { action: "ask", messages: history.slice(-10) });
      typing.remove();
      history.push({ role: "assistant", content: r.reply });
      save();
      add("bot", r.reply);
    } catch (e) {
      typing.remove();
      history.pop(); // let them send it again
      save();
      add("error", e.message || "The assistant couldn't answer just now.");
      input.value = text;
      grow();
    } finally {
      busy = false;
      send.disabled = false;
      input.focus();
    }
  }

  function grow() {
    input.style.height = "auto";
    input.style.height = Math.min(input.scrollHeight, 120) + "px";
  }

  root.querySelectorAll("[data-ai-toggle]").forEach((b) => b.addEventListener("click", () => open(panel.hidden)));
  root.querySelector("[data-ai-reset]").addEventListener("click", () => { history = []; save(); render(); input.focus(); });
  chips.addEventListener("click", (e) => { const c = e.target.closest(".ai-chip"); if (c) ask(c.textContent); });
  form.addEventListener("submit", (e) => { e.preventDefault(); ask(input.value); });
  input.addEventListener("input", grow);
  input.addEventListener("keydown", (e) => {
    if (e.key === "Enter" && !e.shiftKey && !e.isComposing) { e.preventDefault(); ask(input.value); }
  });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape" && !panel.hidden && !document.querySelector("dialog[open]")) open(false); });

  render();
})();
