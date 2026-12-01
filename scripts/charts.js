/* ==========================================================================
   Small SVG charts (no library): single-series columns with hover tooltips.
   Marks: columns at most 24px wide, 4px rounded tops, square at the baseline;
   hairline solid gridlines; one series so no legend (the panel title names it);
   values labelled selectively (the highlighted column only).
   Usage: <div class="chart" data-columns='{"data":[{"label":"Mon","value":120}], "money":true, "highlight":6}'></div>
   ========================================================================== */
(function () {
  "use strict";
  const NS = "http://www.w3.org/2000/svg";
  const el = (tag, attrs, parent) => {
    const n = document.createElementNS(NS, tag);
    Object.entries(attrs || {}).forEach(([k, v]) => n.setAttribute(k, v));
    if (parent) parent.appendChild(n);
    return n;
  };
  const fmtMoney = (v) => "₱" + Number(v).toLocaleString("en-PH", { maximumFractionDigits: 0 });
  const fmtTick = (v, money) => {
    const n = Math.abs(v) >= 10000 ? (v / 1000).toLocaleString("en-PH", { maximumFractionDigits: 1 }) + "K" : Number(v).toLocaleString("en-PH");
    return (money ? "₱" : "") + n;
  };
  function niceMax(v) {
    if (v <= 0) return 1;
    const p = Math.pow(10, Math.floor(Math.log10(v)));
    const f = v / p;
    return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p;
  }

  let tip = null;
  function showTip(text, x, y) {
    if (!tip) { tip = document.createElement("div"); tip.className = "chart-tip"; document.body.appendChild(tip); }
    tip.textContent = text;
    tip.hidden = false;
    const r = tip.getBoundingClientRect();
    tip.style.left = Math.min(window.innerWidth - r.width - 8, Math.max(8, x - r.width / 2)) + "px";
    tip.style.top = Math.max(8, y - r.height - 10) + "px";
  }
  const hideTip = () => { if (tip) tip.hidden = true; };

  function columns(host, cfg) {
    host.innerHTML = "";
    const data = cfg.data || [];
    const W = Math.max(280, host.clientWidth || 600);
    const H = cfg.height || 220;
    const m = { top: 22, right: 8, bottom: 26, left: cfg.money ? 54 : 34 };
    const iw = W - m.left - m.right;
    const ih = H - m.top - m.bottom;
    const max = niceMax(Math.max(...data.map((d) => d.value), 0) * 1.08);
    const svg = el("svg", { viewBox: "0 0 " + W + " " + H, role: "img", "aria-label": cfg.label || "Column chart" }, host);
    const grid = el("g", { class: "grid" }, svg);
    const axis = el("g", { class: "axis" }, svg);
    const ticks = 4;
    for (let i = 0; i <= ticks; i++) {
      const v = (max / ticks) * i;
      const y = m.top + ih - (v / max) * ih;
      el("line", { x1: m.left, x2: W - m.right, y1: y, y2: y, "stroke-width": 1, "shape-rendering": "crispEdges" }, grid);
      const t = el("text", { x: m.left - 8, y: y + 4, "text-anchor": "end" }, axis);
      t.textContent = fmtTick(v, cfg.money);
    }
    const band = iw / Math.max(1, data.length);
    const bw = Math.min(24, band * 0.6);
    const every = Math.max(1, Math.ceil(34 / band)); // thin out x labels when columns are narrow
    data.forEach((d, i) => {
      const x = m.left + band * i + (band - bw) / 2;
      const h = Math.max(d.value > 0 ? 2 : 0, (d.value / max) * ih);
      const y = m.top + ih - h;
      const r = Math.min(4, h, bw / 2);
      // rounded top, square bottom
      const path = h <= 0 ? "" : "M" + x + "," + (y + ih * 0 + h) + " V" + (y + r) + " Q" + x + "," + y + " " + (x + r) + "," + y +
        " H" + (x + bw - r) + " Q" + (x + bw) + "," + y + " " + (x + bw) + "," + (y + r) + " V" + (y + h) + " Z";
      if (path) el("path", { d: path, class: cfg.highlight === i ? "bar bar-hi" : "bar" }, svg);
      if (i % every === 0 || cfg.highlight === i) {
        const lab = el("text", { x: m.left + band * i + band / 2, y: H - 8, "text-anchor": "middle", class: "label" }, axis);
        lab.textContent = d.label;
      }
      if (cfg.highlight === i && d.value > 0) {
        const v = el("text", { x: x + bw / 2, y: y - 6, "text-anchor": "middle", class: "value" }, svg);
        v.textContent = cfg.money ? fmtMoney(d.value) : d.value;
      }
      // hit target: the whole band, bigger than the mark
      const hit = el("rect", { x: m.left + band * i, y: m.top, width: band, height: ih, fill: "transparent", tabindex: 0,
        "aria-label": d.label + ": " + (cfg.money ? fmtMoney(d.value) : d.value) + (d.note ? ", " + d.note : "") }, svg);
      const text = (d.tip || d.label) + ": " + (cfg.money ? fmtMoney(d.value) : d.value) + (d.note ? " (" + d.note + ")" : "");
      hit.addEventListener("mousemove", (e) => showTip(text, e.clientX, e.clientY));
      hit.addEventListener("mouseleave", hideTip);
      hit.addEventListener("focus", () => { const b = hit.getBoundingClientRect(); showTip(text, b.left + b.width / 2, b.top + (ih - h)); });
      hit.addEventListener("blur", hideTip);
    });
    el("line", { x1: m.left, x2: W - m.right, y1: m.top + ih, y2: m.top + ih, stroke: "#d8c5cc", "stroke-width": 1, "shape-rendering": "crispEdges" }, svg);
  }

  function renderAll() {
    document.querySelectorAll("[data-columns]").forEach((h) => columns(h, JSON.parse(h.dataset.columns)));
  }
  renderAll();
  let t;
  window.addEventListener("resize", () => { clearTimeout(t); t = setTimeout(renderAll, 150); });
  window.Charts = { columns, renderAll };
})();
