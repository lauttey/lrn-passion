/* ==========================================================================
   ERD renderer for LRN Passion. Runs in headless Chrome (see tools/erd_render.py).

   Every relationship line is orthogonal: it runs only horizontally or vertically
   and turns at sharp right angles. A line starts at a parent's primary key (right
   side of the table) and ends at the child's foreign key (left side), with crow's
   foot symbols on short straight stubs.

   Two layouts:
   - page.layout (the full diagram): tables sit in module areas from a plan in
     erd_render.py, then a grid router draws every line. Lines from the same key
     share one trunk (a dot marks where they branch), never run on top of another
     line, turn only where no other line is, and cross only at right angles. Lines
     are drawn one key at a time over a white halo, so a small gap shows where one
     line passes over another.
   - otherwise (module pages): ELK's layered layout with orthogonal routing and a
     short verb on each line.
   Input: window.ERD_MODEL, window.ERD_PAGES. Output: window.ERD_RESULT.
   ========================================================================== */
(async function () {
  "use strict";
  const M = window.ERD_MODEL;
  const PAGES = window.ERD_PAGES;
  const FONT = "'DM Sans', 'Segoe UI', Arial, sans-serif";
  const SERIF = "'Lora', Georgia, serif";
  const C = { ink: "#2A1019", ink2: "#5B4A51", muted: "#8A7A80", faint: "#B9AAB0", alt: "#FBF6F8" };
  const ROW = 20, HEAD = 30, PADX = 10, GAP = 18, BOTTOM = 10, PK2 = 30;   // PK2: primary key row with two kinds of lines
  const MARGIN = 50;

  await document.fonts.ready;
  await Promise.all(["400 12px", "500 12px", "600 12px", "700 12px"].map((f) => document.fonts.load(f + " 'DM Sans'")));
  await document.fonts.load("700 30px 'Lora'");

  const cv = document.createElement("canvas").getContext("2d");
  const tw = (s, size, weight, fam) => { cv.font = `${weight || 400} ${size}px ${fam || FONT}`; return cv.measureText(String(s)).width; };
  const esc = (s) => String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  const r1 = (n) => Math.round(n * 10) / 10;
  const modules = Object.fromEntries(M.modules.map((m) => [m.key, m]));
  const tables = Object.fromEntries(M.tables.map((t) => [t.name, t]));
  const order = M.tables.map((t) => t.name);
  const colorOf = (table) => modules[tables[table].module].color;

  const keyText = (c) => {
    const k = [];
    if (c.pk) k.push("PK");
    if (c.fk) k.push("FK");
    if (!c.pk && c.uq) k.push(c.uq === "together" ? "UQ*" : "UQ");
    return k.join(" ");
  };
  const typeText = (c) => c.type + (c.null ? " null" : "");

  /** Size of a table box. Full tables list every column; stubs (tables from another module) only their linked keys. */
  function measure(t, mode, used, dual) {
    const rows = mode === "full" ? t.cols : t.cols.filter((c) => c.pk || used.has(c.name));
    let keyW = 0, nameW = 0, typeW = 0;
    rows.forEach((c) => {
      keyW = Math.max(keyW, tw(keyText(c), 9, 700));
      let nw = tw(c.name, 12, c.pk ? 700 : 400);
      if (c.actor) nw += tw("  → users", 10.5, 600);
      nameW = Math.max(nameW, nw);
      typeW = Math.max(typeW, tw(typeText(c), 10.5, 400));
    });
    keyW = keyW ? Math.ceil(keyW + 9) : 0;
    const head = tw(t.label || t.name, 13.5, 700) + (mode === "stub" ? tw(modules[t.module].name, 9.5, 600) + 16 : 0);
    const width = Math.ceil(Math.max(head + PADX * 2, PADX + keyW + nameW + GAP + typeW + PADX, 180) / 10) * 10;
    const tops = [], hs = [];
    let y = HEAD;
    rows.forEach((c, i) => { const h = i === 0 && dual ? PK2 : ROW; tops.push(y); hs.push(h); y += h; });
    return { rows, tops, hs, keyW, width, height: y + BOTTOM, mode };
  }
  const rowMid = (m, col) => { const i = m.rows.findIndex((c) => c.name === col); return m.tops[i] + m.hs[i] / 2; };

  // ---------------------------------------------------------------- crow's foot symbols
  function parentEnd(card, x, y, dir) {
    const o = [`<line x1="${r1(x + dir * 8)}" y1="${r1(y - 4)}" x2="${r1(x + dir * 8)}" y2="${r1(y + 4)}"/>`];
    if (card === "1") o.push(`<line x1="${r1(x + dir * 12.5)}" y1="${r1(y - 4)}" x2="${r1(x + dir * 12.5)}" y2="${r1(y + 4)}"/>`);
    else o.push(`<circle cx="${r1(x + dir * 16.5)}" cy="${r1(y)}" r="3.6" fill="#fff"/>`);
    return o.join("");
  }
  function childEnd(card, x, y, dir) {
    // x,y is where the line meets the table; dir = +1 when the line comes in from the left
    const o = [];
    const bar = (d) => o.push(`<line x1="${r1(x - dir * d)}" y1="${r1(y - 6.5)}" x2="${r1(x - dir * d)}" y2="${r1(y + 6.5)}"/>`);
    const ring = (d) => o.push(`<circle cx="${r1(x - dir * d)}" cy="${r1(y)}" r="4.2" fill="#fff"/>`);
    const fork = () => {
      o.push(`<line x1="${r1(x - dir * 12)}" y1="${r1(y)}" x2="${r1(x)}" y2="${r1(y - 6.5)}"/>`);
      o.push(`<line x1="${r1(x - dir * 12)}" y1="${r1(y)}" x2="${r1(x)}" y2="${r1(y + 6.5)}"/>`);
    };
    if (card === "0..*") { fork(); ring(17.5); }
    else if (card === "1..*") { fork(); bar(15); }
    else if (card === "0..1") { bar(8); ring(17.5); }
    else { bar(8); bar(13); }
    return o.join("");
  }

  // ---------------------------------------------------------------- tables
  function tableSvg(t, m, x, y, isStub) {
    const mod = modules[t.module];
    const col = mod.color;
    const o = [];
    o.push(`<g transform="translate(${r1(x)},${r1(y)})">`);
    o.push(`<rect x="0" y="0" width="${m.width}" height="${m.height}" rx="5" fill="#fff" stroke="${isStub ? C.faint : col}" stroke-width="${isStub ? 1 : 1.2}"${isStub ? ' stroke-dasharray="4 3"' : ""}/>`);
    o.push(`<path d="M0,5 a5,5 0 0 1 5,-5 h${m.width - 10} a5,5 0 0 1 5,5 v${HEAD - 5} h-${m.width} z" fill="${isStub ? "#F1EAED" : col}"/>`);
    o.push(`<text x="${PADX}" y="${HEAD / 2 + 5}" font-size="13.5" font-weight="700" fill="${isStub ? C.ink : "#fff"}">${esc(t.label || t.name)}</text>`);
    if (isStub) o.push(`<text x="${m.width - PADX}" y="${HEAD / 2 + 4}" font-size="9.5" font-weight="600" fill="${col}" text-anchor="end">${esc(mod.name)}</text>`);
    m.rows.forEach((c, i) => {
      const ry = m.tops[i], rh = m.hs[i], base = ry + rh / 2 + 4;
      if (i % 2 === 1) o.push(`<rect x="1" y="${ry}" width="${m.width - 2}" height="${rh}" fill="${C.alt}"/>`);
      const k = keyText(c);
      if (k) o.push(`<text x="${PADX}" y="${base - 0.5}" font-size="9" font-weight="700" fill="${c.pk ? col : C.muted}" letter-spacing=".2">${k}</text>`);
      let name = `<tspan font-weight="${c.pk ? 700 : 400}">${esc(c.name)}</tspan>`;
      if (c.actor) name += `<tspan font-size="10.5" font-weight="600" fill="${modules.access.color}">  → users</tspan>`;
      o.push(`<text x="${PADX + m.keyW}" y="${base}" font-size="12" fill="${C.ink}">${name}</text>`);
      o.push(`<text x="${m.width - PADX}" y="${base}" font-size="10.5" fill="${C.muted}" text-anchor="end">${esc(c.type)}${c.null ? `<tspan fill="${C.faint}"> null</tspan>` : ""}</text>`);
    });
    o.push("</g>");
    return o.join("");
  }

  // ---------------------------------------------------------------- reading guide
  /** Word-wrapped text made of plain and highlighted runs. Returns svg + height. */
  function para(parts, maxW, y0) {
    const o = [];
    let x = 0, y = y0, line = [];
    const flush = () => { if (line.length) o.push(`<text x="0" y="${y}" font-size="12" fill="${C.ink}">${line.join("")}</text>`); y += 18; line = []; x = 0; };
    parts.forEach(([text, hi]) => {
      text.split(/(\s+)/).forEach((wd) => {
        if (!wd) return;
        const w = tw(wd, 12, hi ? 600 : 400);
        if (wd.trim() && x + w > maxW) flush();
        if (!wd.trim() && x === 0) return;
        line.push(hi ? `<tspan font-weight="600" fill="${modules.access.color}">${esc(wd)}</tspan>` : esc(wd));
        x += w;
      });
    });
    flush();
    return { svg: o.join(""), y };
  }

  function legendSvg(maxW, opts) {
    const o = [];
    let y = 0, x = 0;
    const label = (text) => { o.push(`<text x="0" y="${y + 10}" font-size="10.5" font-weight="700" fill="${C.muted}" letter-spacing=".7">${text}</text>`); y += 24; };
    if (opts.modules) {
      label("MODULES");
      opts.modules.forEach((k) => {
        const m = modules[k];
        const w = tw(m.name, 12, 600) + 20;
        if (x + w > maxW) { x = 0; y += 24; }
        o.push(`<rect x="${x}" y="${y}" width="14" height="14" rx="3" fill="${m.color}"/><text x="${x + 20}" y="${y + 11.5}" font-size="12" font-weight="600" fill="${C.ink}">${esc(m.name)}</text>`);
        x += w + 22;
      });
      y += 40;
    }
    label("HOW MANY");
    x = 0;
    [["1", "exactly one"], ["0..1", "zero or one"], ["1..*", "one or many"], ["0..*", "zero or many"]].forEach(([card, text]) => {
      const len = 46;
      const w = len + 10 + tw(text, 12, 400);
      if (x + w > maxW) { x = 0; y += 28; }
      o.push(`<g stroke="${C.ink}" stroke-width="1.5" fill="none"><line x1="${x}" y1="${y + 8}" x2="${x + len}" y2="${y + 8}"/>${childEnd(card, x + len, y + 8, 1)}</g>`);
      o.push(`<text x="${x + len + 10}" y="${y + 12}" font-size="12" fill="${C.ink}">${text}</text>`);
      x += w + 28;
    });
    y += 42;
    label("KEYS");
    x = 0;
    [["PK", "primary key"], ["FK", "foreign key"], ["UQ", "unique"], ["UQ*", "unique together with the other UQ* columns"]].forEach(([k, text]) => {
      const kw = tw(k, 10, 700) + 6;
      const w = kw + tw(text, 12, 400);
      if (x + w > maxW) { x = 0; y += 22; }
      o.push(`<text x="${x}" y="${y + 6}" font-size="10" font-weight="700" fill="${modules.access.color}">${k}</text>`);
      o.push(`<text x="${x + kw}" y="${y + 6}" font-size="12" fill="${C.ink}">${esc(text)}</text>`);
      x += w + 26;
    });
    y += 36;
    label("LINES");
    (opts.lines || []).forEach((parts, i) => {
      const p = para(parts, maxW, y + 6);
      o.push(p.svg);
      y = p.y + (i < opts.lines.length - 1 ? 6 : 0);
    });
    return { svg: o.join(""), height: y };
  }
  const LINE_NOTES = {
    planned: [
      [["Read a line from the primary key on the right side of a table to the foreign key on the left side of another table. The symbol at each end says how many rows match.", false]],
      [["A line takes the color of the module that holds the primary key. A dot marks where lines from the same key split; a small gap means one line passes over another without joining it.", false]],
      [["→ users", true], [" marks a column that records the staff member or admin who did something, like who rang up an order or graded a shift. These 14 links to users are listed in the tables instead of drawn.", false]],
    ],
    module: [
      [["Read a line from the primary key on the right side of a table to the foreign key on the left side of another table. The word on the line says how they relate.", false]],
      [["→ users", true], [" marks a column that records the staff member or admin who did something. Those links to users are listed in the tables instead of drawn.", false]],
    ],
  };

  function headerSvg(page, width, legend) {
    const o = [];
    o.push(`<text x="0" y="34" font-family="${SERIF}" font-size="32" font-weight="700" fill="${C.ink}">${esc(page.title)}</text>`);
    o.push(`<text x="0" y="62" font-size="15" fill="${C.ink2}">${esc(page.subtitle)}</text>`);
    let h = 80;
    if (legend) {
      const lg = legendSvg(Math.min(width, 1000), legend);
      o.push(`<g transform="translate(0,${h + 18})">${lg.svg}</g>`);
      h += 18 + lg.height;
    }
    return { svg: o.join(""), height: h + 26 };
  }

  function svgOpen(W, H) {
    return `<svg xmlns="http://www.w3.org/2000/svg" width="${W}" height="${H}" viewBox="0 0 ${W} ${H}" font-family="${FONT}">` +
      `<style>@font-face{font-family:'DM Sans';src:url(data:font/woff;base64,${window.ERD_FONTS.dmsans}) format('woff');font-weight:100 1000}` +
      `@font-face{font-family:'Lora';src:url(data:font/woff;base64,${window.ERD_FONTS.lora}) format('woff');font-weight:400 700}</style>` +
      `<rect width="${W}" height="${H}" fill="#fff"/>`;
  }

  /** Relationships drawn on a page, plus the measured tables. */
  function pageModel(page) {
    const show = order.filter((n) => page.tables.includes(n) || (page.stubs || []).includes(n));
    const full = new Set(page.tables);
    const inPage = new Set(show);
    const rels = M.rels.filter((r) => r.draw && inPage.has(r.parent) && inPage.has(r.child) && (full.has(r.parent) || full.has(r.child)))
      .map((r) => Object.assign({}, r));
    const used = Object.fromEntries(show.map((n) => [n, new Set()]));
    rels.forEach((r) => { used[r.parent].add(r.pcol); used[r.child].add(r.ccol); });
    // a primary key with lines of two different "how many" kinds gets two ports, 10 px apart, in a taller row
    const cardsAt = {};
    rels.forEach((r) => { (cardsAt[r.parent + "." + r.pcol] = cardsAt[r.parent + "." + r.pcol] || new Set()).add(r.pcard); });
    const dual = new Set(Object.keys(cardsAt).filter((k) => cardsAt[k].size > 1).map((k) => k.split(".")[0]));
    const met = Object.fromEntries(show.map((n) => [n, measure(tables[n], full.has(n) ? "full" : "stub", used[n], dual.has(n))]));
    const portOrder = (page.layout && page.layout.portOrder) || {};
    rels.forEach((r) => {
      const cards = portOrder[r.parent] || [...cardsAt[r.parent + "." + r.pcol]].sort();
      r.srcOff = cardsAt[r.parent + "." + r.pcol].size > 1 ? (cards.indexOf(r.pcard) === 0 ? -5 : 5) : 0;
      r.net = `${r.parent}.${r.pcol}.${r.pcard}`;
    });
    return { show, full, rels, met };
  }

  // ================================================================ ELK layout (module pages)
  const elk = new ELK();
  async function elkPage(page) {
    const { show, full, rels, met } = pageModel(page);
    const ports = Object.fromEntries(show.map((n) => [n, []]));
    const made = new Set();
    rels.forEach((r) => {
      r.src = r.net + ".E";
      r.dst = `${r.child}.${r.ccol}.W`;
      if (!made.has(r.src)) {
        made.add(r.src);
        ports[r.parent].push({ id: r.src, x: met[r.parent].width, y: rowMid(met[r.parent], r.pcol) + r.srcOff, width: 0, height: 0, layoutOptions: { "elk.port.side": "EAST" } });
      }
      if (!made.has(r.dst)) {
        made.add(r.dst);
        ports[r.child].push({ id: r.dst, x: 0, y: rowMid(met[r.child], r.ccol), width: 0, height: 0, layoutOptions: { "elk.port.side": "WEST" } });
      }
    });
    const graph = {
      id: "root",
      layoutOptions: {
        "elk.algorithm": "layered", "elk.direction": "RIGHT", "elk.edgeRouting": "ORTHOGONAL",
        "elk.layered.spacing.nodeNodeBetweenLayers": String(page.layerGap || 120), "elk.spacing.nodeNode": String(page.nodeGap || 40),
        "elk.layered.spacing.edgeNodeBetweenLayers": "30", "elk.layered.spacing.edgeEdgeBetweenLayers": "12",
        "elk.spacing.edgeEdge": "12", "elk.spacing.edgeNode": "24", "elk.spacing.componentComponent": "70",
        "elk.layered.nodePlacement.strategy": "NETWORK_SIMPLEX", "elk.layered.crossingMinimization.strategy": "LAYER_SWEEP",
        "elk.layered.thoroughness": "40", "elk.layered.considerModelOrder.strategy": "NODES_AND_EDGES",
        "elk.layered.unnecessaryBendpoints": "true", "elk.edgeLabels.placement": "CENTER", "elk.layered.edgeLabels.sideSelection": "ALWAYS_UP",
        "elk.separateConnectedComponents": "true", "elk.aspectRatio": "1.6",
      },
      children: show.map((n) => ({ id: n, width: met[n].width, height: met[n].height, ports: ports[n], layoutOptions: { "elk.portConstraints": "FIXED_POS" } })),
      edges: rels.map((r, i) => ({ id: "e" + i, sources: [r.src], targets: [r.dst],
        labels: [{ id: "l" + i, text: r.verb, width: Math.ceil(tw(r.verb, 10, 600)) + 8, height: 15 }] })),
    };
    const res = await elk.layout(graph);
    const abs = {};
    res.children.forEach((n) => { abs[n.id] = { x: n.x, y: n.y }; });
    const width = Math.max(Math.ceil(res.width), 980);
    const head = headerSvg(page, width, { modules: page.legendModules, lines: LINE_NOTES.module });
    const W = width + MARGIN * 2;
    const H = Math.ceil(res.height) + head.height + MARGIN * 2;
    const o = [svgOpen(W, H), `<g transform="translate(${MARGIN},${MARGIN})">${head.svg}</g><g transform="translate(${MARGIN},${MARGIN + head.height})">`];
    const lines = [], ends = [], labels = [];
    res.edges.forEach((e, i) => {
      const r = rels[i];
      const s = e.sections[0];
      const pts = [s.startPoint, ...(s.bendPoints || []), s.endPoint].map((p) => [p.x, p.y]);
      const color = colorOf(r.parent);
      const d = "M" + pts.map((p) => r1(p[0]) + "," + r1(p[1])).join(" L");
      lines.push(`<path d="${d}" fill="none" stroke="#fff" stroke-width="6"/><path d="${d}" fill="none" stroke="${color}" stroke-width="1.5" stroke-linejoin="miter"/>`);
      const ds = Math.sign(pts[1][0] - pts[0][0]) || 1;
      const de = Math.sign(pts[pts.length - 1][0] - pts[pts.length - 2][0]) || 1;
      ends.push(`<g stroke="${color}" stroke-width="1.5" fill="none">${parentEnd(r.pcard, pts[0][0], pts[0][1], ds)}${childEnd(r.ccard, pts[pts.length - 1][0], pts[pts.length - 1][1], de)}</g>`);
      (e.labels || []).forEach((lb) => {
        labels.push(`<rect x="${r1(lb.x)}" y="${r1(lb.y)}" width="${lb.width}" height="${lb.height}" rx="3" fill="#fff"/>` +
          `<text x="${r1(lb.x + lb.width / 2)}" y="${r1(lb.y + 11)}" font-size="10" font-weight="600" fill="${color}" text-anchor="middle">${esc(lb.text)}</text>`);
      });
    });
    o.push(lines.join(""));
    show.forEach((n) => o.push(tableSvg(tables[n], met[n], abs[n].x, abs[n].y, !full.has(n))));
    o.push(ends.join(""), labels.join(""), "</g></svg>");
    return { key: page.key, title: page.title, svg: o.join(""), width: W, height: H, edges: rels.length, tables: show.length };
  }

  // ================================================================ planned layout + grid router (full diagram)
  const GRID = 10, STUB = 30, HCLEAR = 26, VCLEAR = 12;
  const ZP = { top: 64, side: 30, bottom: 30 };
  const snapUp = (v) => Math.ceil(v / GRID) * GRID;

  /**
   * Place tables from the plan. Zones sit in rows; each zone is a list of columns; each column a list of
   * tables, each optionally with y (top, in zone content coordinates) or align (the foreign key column to line
   * up with its parent's key, when the parent sits earlier in the same row). Repeated a few times so "after"
   * rules can refer to tables in later rows.
   */
  function place(page, met, rels) {
    const L = page.layout;
    const TGAP = L.tableGap, ZGAP = L.zoneGap, RGAP = L.rowGap;
    const relFor = (t, ccol) => rels.find((r) => r.child === t && r.ccol === ccol);
    const portY = (r, p) => p.y + rowMid(met[r.parent], r.pcol) + r.srcOff;
    const warn = [];
    let pos = {}, zones = {};
    /*
     * Tops of the tables in one zone. cy holds tops already known in zone content coordinates (the top zones of a
     * row share one map, so a table can line up with a parent in a zone to its left). A table whose parent sits
     * elsewhere lines up with where the parent was in the previous pass ("abs").
     */
    const zoneItems = (key, cy, prev, prevZones) => {
      const colGap = (L.colGaps || {})[key] || L.colGap;
      let cx = 0;
      const items = [];
      L.zones[key].forEach((col) => {
        const list = col.map((it) => (typeof it === "string" ? { t: it } : it));
        const w = Math.max(...list.map((it) => met[it.t].width));
        let y = null;
        list.forEach((it) => {
          let top = y === null ? 0 : y, abs = false;
          if (it.y !== undefined) top = it.y;
          else if (it.align) {
            const r = relFor(it.t, it.align);
            if (!r) warn.push(`align ${it.t}.${it.align}: no such line`);
            else if (cy[r.parent] !== undefined) top = cy[r.parent] + rowMid(met[r.parent], r.pcol) + r.srcOff - rowMid(met[it.t], it.align);
            else if (prev[r.parent] && prevZones[key]) {
              const z = prevZones[key];
              top = portY(r, prev[r.parent]) - rowMid(met[it.t], it.align) - (z.y + ZP.top) + z.norm;
              abs = true;
            }
          }
          top += it.dy || 0;
          if (y !== null && top < y) { warn.push(`${it.t} overlaps the table above it (wanted ${top}, min ${y})`); top = y; }
          items.push({ t: it.t, cx, dx: it.right ? w - met[it.t].width : 0, abs });
          cy[it.t] = top;
          y = top + met[it.t].height + TGAP;
        });
        cx += w + colGap;
      });
      return { items, w: cx - colGap };
    };
    for (let pass = 0; pass < 6; pass++) {
      const prev = pos, prevZones = zones;
      pos = {}; zones = {}; warn.length = 0;
      let rowY = 0;
      L.rows.forEach((row) => {
        const stacks = row.map((e) => (Array.isArray(e) ? e : [e]));
        const shared = {};
        const zc = {};
        stacks.forEach((stack) => stack.forEach((key, si) => {
          if (key === "legend") return;
          const cy = si === 0 ? shared : {};
          zc[key] = zoneItems(key, cy, prev, prevZones);
          zc[key].cy = cy;
        }));
        // shift content so the highest table (not counting ones lined up with another row) starts at 0
        const groups = new Map();
        Object.entries(zc).forEach(([key, c]) => { if (!groups.has(c.cy)) groups.set(c.cy, []); groups.get(c.cy).push(key); });
        groups.forEach((keys, cy) => {
          const free = keys.flatMap((k) => zc[k].items.filter((i) => !i.abs).map((i) => cy[i.t]));
          const m = Math.min(0, ...free);
          Object.keys(cy).forEach((t) => { cy[t] -= m; });
          keys.forEach((k) => {
            zc[k].norm = m;
            zc[k].items.forEach((i) => { if (i.abs && cy[i.t] < 0) { warn.push(`${i.t} wanted to sit ${-cy[i.t]} px above its area`); cy[i.t] = 0; } });
          });
        });
        const size = (key) => {
          if (key === "legend") return { w: L.legendWidth, h: snapUp(legendSvg(L.legendWidth - 60, { modules: M.modules.map((m) => m.key), lines: LINE_NOTES.planned }).height + 66 + 34) };
          const c = zc[key];
          return { w: snapUp(c.w + ZP.side * 2), h: snapUp(Math.max(...c.items.map((i) => c.cy[i.t] + met[i.t].height)) + ZP.top + ZP.bottom) };
        };
        let x = 0, rowH = 0;
        stacks.forEach((stack) => {
          const sizes = stack.map(size);
          const sw = Math.max(...sizes.map((s) => s.w));
          let zx = x;
          stack.forEach((key) => ((L.after || {})[key] || []).forEach(([mine, other, gap]) => {
            const o = pos[other] || prev[other];
            if (!o || key === "legend") return;
            const it = zc[key].items.find((i) => i.t === mine);
            zx = Math.max(zx, o.x + o.w + gap - ZP.side - it.cx - it.dx);
          }));
          stack.forEach((key) => { if ((L.minX || {})[key] !== undefined) zx = Math.max(zx, L.minX[key]); });
          zx = snapUp(zx);
          let y = rowY;
          stack.forEach((key, si) => {
            zones[key] = { x: zx, y, w: sw, h: sizes[si].h, norm: key === "legend" ? 0 : zc[key].norm };
            if (key !== "legend") zc[key].items.forEach((i) => {
              pos[i.t] = { x: zx + ZP.side + i.cx + i.dx, y: y + ZP.top + zc[key].cy[i.t], w: met[i.t].width, h: met[i.t].height };
            });
            y += sizes[si].h + RGAP;
          });
          rowH = Math.max(rowH, y - RGAP - rowY);
          x = zx + sw + ZGAP;
        });
        // stretch the bottom zone of every stack to the row's height
        stacks.forEach((stack) => { const z = zones[stack[stack.length - 1]]; z.h = rowY + rowH - z.y; });
        rowY += rowH + RGAP;
      });
    }
    return { pos, zones, warn };
  }

  /** Binary heap of (state, priority). */
  class Heap {
    constructor() { this.s = []; this.p = []; }
    get size() { return this.s.length; }
    push(st, pr) {
      const s = this.s, p = this.p;
      let i = s.length; s.push(st); p.push(pr);
      while (i > 0) { const j = (i - 1) >> 1; if (p[j] <= pr) break; s[i] = s[j]; p[i] = p[j]; i = j; }
      s[i] = st; p[i] = pr;
    }
    pop() {
      const s = this.s, p = this.p;
      const top = s[0], ls = s.pop(), lp = p.pop();
      if (s.length) {
        let i = 0;
        const n = s.length;
        for (;;) {
          let c = 2 * i + 1;
          if (c >= n) break;
          if (c + 1 < n && p[c + 1] < p[c]) c++;
          if (p[c] >= lp) break;
          s[i] = s[c]; p[i] = p[c]; i = c;
        }
        s[i] = ls; p[i] = lp;
      }
      return top;
    }
  }

  function routeAll(pos, zones, rels, met, opts) {
    const BEND = opts.bend ?? 80, CROSS = opts.cross ?? 60, BRANCH = opts.branch ?? 30, NEAR = opts.near ?? 6, EDGE = opts.edge ?? 8;
    let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
    Object.values(zones).forEach((z) => { minX = Math.min(minX, z.x); minY = Math.min(minY, z.y); maxX = Math.max(maxX, z.x + z.w); maxY = Math.max(maxY, z.y + z.h); });
    minX -= 60; minY -= 60; maxX += 60; maxY += 60;
    rels.forEach((r) => {
      const p = pos[r.parent], c = pos[r.child];
      r.sy = p.y + rowMid(met[r.parent], r.pcol) + r.srcOff;
      r.sx0 = p.x + p.w; r.sx = r.sx0 + STUB;
      r.ty = c.y + rowMid(met[r.child], r.ccol);
      r.tx0 = c.x; r.tx = r.tx0 - STUB;
    });
    const xsS = new Set(), ysS = new Set();
    for (let x = minX; x <= maxX; x += GRID) xsS.add(x);
    for (let y = minY; y <= maxY; y += GRID) ysS.add(y);
    rels.forEach((r) => { xsS.add(r.sx); xsS.add(r.tx); ysS.add(r.sy); ysS.add(r.ty); });
    const xs = [...xsS].sort((a, b) => a - b), ys = [...ysS].sort((a, b) => a - b);
    const NX = xs.length, NY = ys.length, N = NX * NY;
    const xi = new Map(xs.map((v, i) => [v, i])), yi = new Map(ys.map((v, i) => [v, i]));
    const idxOf = (x, y) => yi.get(y) * NX + xi.get(x);
    const px = (idx) => xs[idx % NX], py = (idx) => ys[(idx / NX) | 0];

    // obstacles: tables with clearance, module titles, the reading guide
    const blocked = new Uint8Array(N);
    const block = (x0, y0, x1, y1) => {
      for (let j = 0; j < NY; j++) {
        if (ys[j] < y0 || ys[j] > y1) continue;
        for (let i = 0; i < NX; i++) if (xs[i] >= x0 && xs[i] <= x1) blocked[j * NX + i] = 1;
      }
    };
    Object.values(pos).forEach((p) => block(p.x - HCLEAR, p.y - VCLEAR, p.x + p.w + HCLEAR, p.y + p.h + VCLEAR));
    Object.entries(zones).forEach(([k, z]) => {
      if (k === "legend") block(z.x - 10, z.y - 10, z.x + z.w + 10, z.y + z.h + 10);
      else block(z.x + 10, z.y + 8, z.x + 40 + z.titleW, z.y + 50);
    });
    // running along (not across) a module border looks like part of the border: make it cost more
    const alongH = new Uint8Array(N), alongV = new Uint8Array(N);
    Object.entries(zones).forEach(([k, z]) => {
      for (let j = 0; j < NY; j++) for (let i = 0; i < NX; i++) {
        const x = xs[i], y = ys[j];
        const inX = x >= z.x - 10 && x <= z.x + z.w + 10, inY = y >= z.y - 10 && y <= z.y + z.h + 10;
        if (inX && (Math.abs(y - z.y) <= 10 || Math.abs(y - (z.y + z.h)) <= 10)) alongH[j * NX + i] = 1;
        if (inY && (Math.abs(x - z.x) <= 10 || Math.abs(x - (z.x + z.w)) <= 10)) alongV[j * NX + i] = 1;
      }
    });

    const hOcc = new Int16Array(N).fill(-1), vOcc = new Int16Array(N).fill(-1);
    const nodeNet = new Int16Array(N).fill(-1), nodeKind = new Uint8Array(N);   // 1 straight across, 2 straight down, 3 bend / end / branch
    const nets = {};
    let netNo = 0;
    const netOf = (key) => (nets[key] = nets[key] || { id: netNo++, key, points: [], edges: [], junctions: [] });
    // stub ends are kept free for their own line (-2 until it is routed)
    rels.forEach((r) => { const p = idxOf(r.sx, r.sy), q = idxOf(r.tx, r.ty); nodeKind[p] = 3; nodeKind[q] = 3; nodeNet[p] = -2; nodeNet[q] = -2; });

    const step = [1, -1, NX, -NX];          // E, W, S, N
    const canMove = (idx, d) => {
      const i = idx % NX;
      if (d === 0) return i + 1 < NX; if (d === 1) return i > 0; if (d === 2) return idx + NX < N; return idx - NX >= 0;
    };
    const segOcc = (idx, d) => (d === 0 ? hOcc[idx] : d === 1 ? hOcc[idx - 1] : d === 2 ? vOcc[idx] : vOcc[idx - NX]);
    const setSeg = (idx, d, v) => { if (d === 0) hOcc[idx] = v; else if (d === 1) hOcc[idx - 1] = v; else if (d === 2) vOcc[idx] = v; else vOcc[idx - NX] = v; };

    function astar(starts, goal, net) {
      const g = new Float64Array(N * 4).fill(Infinity);
      const prev = new Int32Array(N * 4).fill(-1);
      const heap = new Heap();
      const gx = px(goal), gy = py(goal);
      const h = (idx) => Math.abs(px(idx) - gx) + Math.abs(py(idx) - gy);
      starts.forEach((s) => { const st = s.idx * 4 + s.dir; if (s.g < g[st]) { g[st] = s.g; prev[st] = -2; heap.push(st, s.g + h(s.idx)); } });
      let best = -1, bestCost = Infinity;
      while (heap.size) {
        const st = heap.pop();
        const idx = st >> 2, dir = st & 3, gc = g[st];
        if (gc > g[st]) continue;
        if (gc + h(idx) >= bestCost) break;
        if (idx === goal) {
          if (dir === 1) continue;
          const total = gc + (dir === 0 ? 0 : BEND);
          if (total < bestCost) { bestCost = total; best = st; }
          continue;
        }
        for (let d = 0; d < 4; d++) {
          if (d === (dir ^ 1) || !canMove(idx, d)) continue;
          const n = idx + step[d];
          if (blocked[n]) continue;
          const so = segOcc(idx, d);
          if (so >= 0 && so !== net) continue;
          let cost = Math.abs(px(n) - px(idx)) + Math.abs(py(n) - py(idx));
          if (d !== dir) {
            if (nodeNet[idx] >= 0 && nodeNet[idx] !== net) continue;   // never turn on another line
            cost += BEND;
          }
          const nn = nodeNet[n];
          if (nn === -2 && n !== goal) continue;                     // someone's stub end
          if (nn >= 0 && nn !== net) {
            const k = nodeKind[n];
            if (k >= 3) continue;
            if ((k === 1 && d < 2) || (k === 2 && d >= 2)) continue;   // running along another line
            cost += CROSS;
          } else if (nn === net && so !== net) {
            cost += 500;   // don't touch your own lines again
          }
          // keep a grid step away from other lines and off module borders
          const sides = d < 2 ? [NX, -NX] : [1, -1];
          for (const o of sides) { const q = n + o; if (q >= 0 && q < N && nodeNet[q] >= 0 && nodeNet[q] !== net) cost += NEAR; }
          if (d < 2 ? alongH[n] : alongV[n]) cost += EDGE;
          const ns = n * 4 + d;
          const ng = gc + cost;
          if (ng < g[ns]) { g[ns] = ng; prev[ns] = st; heap.push(ns, ng + h(n)); }
        }
      }
      if (best < 0) return null;
      const path = [];
      let st = best;
      for (;;) { path.push(st >> 2); const p = prev[st]; if (p === -2) break; st = p; }
      return { path: path.reverse(), cost: bestCost };
    }

    // route lines one at a time: by the order in the plan, then shortest first
    const rank = (r) => { const i = (opts.first || []).indexOf(r.net); return i < 0 ? 1e9 : i; };
    const todo = rels.slice().sort((a, b) => rank(a) - rank(b) ||
      (Math.abs(a.sx - a.tx) + Math.abs(a.sy - a.ty)) - (Math.abs(b.sx - b.tx) + Math.abs(b.sy - b.ty)));
    const failed = [];
    todo.forEach((r) => {
      const net = netOf(r.net);
      const startIdx = idxOf(r.sx, r.sy), goal = idxOf(r.tx, r.ty);
      let starts = [];
      if (!net.points.length) starts.push({ idx: startIdx, dir: 0, g: 0 });
      else {
        net.points.forEach((p) => {
          for (let d = 0; d < 4; d++) {
            if (!canMove(p, d) || segOcc(p, d) === net.id) continue;
            const k = nodeKind[p];
            // branch out of a straight run sideways, or carry on past a bend; never from the stub end or a crossing
            if (p === startIdx || k === 4) continue;
            if (k === 1 && d < 2) continue;
            if (k === 2 && d >= 2) continue;
            starts.push({ idx: p, dir: d, g: BRANCH });
          }
        });
        if (!starts.length) starts.push({ idx: startIdx, dir: 0, g: 0 });
      }
      nodeNet[goal] = -1;
      if (!net.points.length) nodeNet[startIdx] = -1;
      let undo = null;
      if (r.parent === r.child && (opts.loopBelow || []).includes(r.parent)) {
        // keep the loop off the top of its own table
        const p = pos[r.parent];
        undo = [];
        for (let j = 0; j < NY; j++) {
          if (ys[j] < p.y - 80 || ys[j] >= p.y) continue;
          for (let i = 0; i < NX; i++) if (xs[i] >= p.x - 60 && xs[i] <= p.x + p.w + 60 && !blocked[j * NX + i]) { blocked[j * NX + i] = 1; undo.push(j * NX + i); }
        }
      }
      const res = astar(starts, goal, net.id);
      if (undo) undo.forEach((q) => { blocked[q] = 0; });
      if (!res) { failed.push(r); r.path = null; nodeNet[goal] = -2; return; }
      const path = res.path;
      r.path = path;
      r.cost = res.cost;
      r.branch = net.points.length > 0 && path[0] !== startIdx;
      r.crossings = 0;
      for (let i = 0; i < path.length; i++) {
        const p = path[i];
        const dIn = i > 0 ? step.indexOf(p - path[i - 1]) : -1;
        const dOut = i < path.length - 1 ? step.indexOf(path[i + 1] - p) : -1;
        if (dOut >= 0) setSeg(p, dOut, net.id);
        if (nodeNet[p] >= 0 && nodeNet[p] !== net.id) { nodeKind[p] = 4; r.crossings++; continue; }   // a crossing
        let kind = i === 0 || i === path.length - 1 || dIn !== dOut ? 3 : dIn < 2 ? 1 : 2;
        if (nodeNet[p] === net.id && nodeKind[p] && nodeKind[p] !== kind) kind = 3;
        nodeNet[p] = net.id;
        nodeKind[p] = Math.max(nodeKind[p], kind);
        net.points.push(p);
      }
      if (r.branch) { net.junctions.push(path[0]); nodeKind[path[0]] = 3; }
      net.edges.push(r);
    });
    // grid paths to corner points; count bends and crossings
    let bends = 0, crossings = 0;
    rels.forEach((r) => {
      if (!r.path) return;
      const pts = r.path.map((p) => [px(p), py(p)]);
      const out = [pts[0]];
      for (let i = 1; i < pts.length - 1; i++) {
        const a = out[out.length - 1], b = pts[i], c = pts[i + 1];
        if ((a[0] === b[0] && b[0] === c[0]) || (a[1] === b[1] && b[1] === c[1])) continue;
        out.push(b);
      }
      out.push(pts[pts.length - 1]);
      r.pts = out;
      r.bends = out.length - 2 + (out[out.length - 1][1] !== out[out.length - 2][1] ? 1 : 0) + (!r.branch && out[1][1] !== out[0][1] ? 1 : 0);
      bends += r.bends;
      crossings += r.crossings;
    });
    const junctionPts = Object.values(nets).flatMap((n) => n.junctions.map((j) => ({ x: px(j), y: py(j), key: n.key })));
    return { nets, failed, junctionPts, bends, crossings };
  }

  function plannedPage(page) {
    const { show, full, rels, met } = pageModel(page);
    const { pos, zones, warn } = place(page, met, rels);
    Object.entries(zones).forEach(([k, z]) => { z.titleW = k === "legend" ? 0 : Math.ceil(tw(modules[k].name, 16, 700)); });
    const routed = routeAll(pos, zones, rels, met, page.layout.route || {});
    let maxX = 0, maxY = 0;
    Object.values(zones).forEach((z) => { maxX = Math.max(maxX, z.x + z.w); maxY = Math.max(maxY, z.y + z.h); });
    const head = headerSvg(page, maxX, null);
    const W = maxX + MARGIN * 2, H = maxY + head.height + MARGIN * 2;
    const o = [svgOpen(W, H), `<g transform="translate(${MARGIN},${MARGIN})">${head.svg}</g><g transform="translate(${MARGIN},${MARGIN + head.height})">`];
    // module areas (borders sit half a grid step off the routing grid) and the reading guide
    Object.entries(zones).forEach(([k, z]) => {
      const x = z.x + 5, y = z.y + 5, w = z.w - 10, h = z.h - 10;
      if (k === "legend") {
        o.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="12" fill="#FCFAFB" stroke="#E6DADF" stroke-width="1.2"/>`);
        o.push(`<text x="${z.x + 30}" y="${z.y + 40}" font-size="16" font-weight="700" fill="${C.ink}">How to read this diagram</text>`);
        const lg = legendSvg(z.w - 60, { modules: M.modules.map((m) => m.key), lines: LINE_NOTES.planned });
        o.push(`<g transform="translate(${z.x + 30},${z.y + 66})">${lg.svg}</g>`);
        return;
      }
      const m = modules[k];
      o.push(`<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="12" fill="${m.color}0A" stroke="${m.color}55" stroke-width="1.2"/>`);
      o.push(`<text x="${z.x + 30}" y="${z.y + 40}" font-size="16" font-weight="700" fill="${m.color}">${esc(m.name)}</text>`);
    });
    // one key at a time: halo, then line, so later lines leave a small gap where they pass over earlier ones
    const ends = [];
    Object.values(routed.nets).sort((a, b) => a.id - b.id).forEach((net) => {
      if (!net.edges.length) return;
      const first = net.edges[0];
      const color = colorOf(first.parent);
      const paths = [`M${first.sx0},${first.sy} H${first.sx}`];
      net.edges.forEach((r) => {
        paths.push("M" + r.pts.map((p) => p[0] + "," + p[1]).join(" L"));
        paths.push(`M${r.tx},${r.ty} H${r.tx0}`);
        ends.push(`<g stroke="${color}" stroke-width="1.5" fill="none">${childEnd(r.ccard, r.tx0, r.ty, 1)}</g>`);
      });
      ends.push(`<g stroke="${color}" stroke-width="1.5" fill="none">${parentEnd(first.pcard, first.sx0, first.sy, 1)}</g>`);
      const d = paths.join(" ");
      o.push(`<path d="${d}" fill="none" stroke="#fff" stroke-width="7" stroke-linejoin="miter" stroke-linecap="square"/>`);
      o.push(`<path d="${d}" fill="none" stroke="${color}" stroke-width="1.6" stroke-linejoin="miter" stroke-linecap="square"/>`);
    });
    routed.junctionPts.forEach((j) => {
      const r = rels.find((rr) => rr.net === j.key);
      o.push(`<circle cx="${j.x}" cy="${j.y}" r="3.4" fill="${colorOf(r.parent)}"/>`);
    });
    routed.failed.forEach((r) => o.push(`<path d="M${r.sx0},${r.sy} L${r.tx0},${r.ty}" stroke="red" stroke-width="2" stroke-dasharray="6 4" fill="none"/>`));
    show.forEach((n) => o.push(tableSvg(tables[n], met[n], pos[n].x, pos[n].y, !full.has(n))));
    o.push(ends.join(""), "</g></svg>");
    const stats = {
      failed: routed.failed.map((r) => r.net + " -> " + r.child + "." + r.ccol), bends: routed.bends, crossings: routed.crossings, warn,
      sizes: Object.fromEntries(show.map((n) => [n, [met[n].width, met[n].height]])),
      zones: Object.fromEntries(Object.entries(zones).map(([k, z]) => [k, [z.x, z.y, z.w, z.h]])),
      pos: Object.fromEntries(show.map((n) => [n, [pos[n].x, pos[n].y]])),
      routes: rels.map((r) => `${r.parent}->${r.child}.${r.ccol}: bends ${r.bends} cross ${r.crossings} len ${r.pts ? r.pts.reduce((s, p, i, a) => s + (i ? Math.abs(p[0] - a[i - 1][0]) + Math.abs(p[1] - a[i - 1][1]) : 0), 0) : -1}`),
    };
    return { key: page.key, title: page.title, svg: o.join(""), width: W, height: H, edges: rels.length, tables: show.length, stats };
  }

  const out = [];
  for (const page of PAGES) {
    try {
      out.push(page.layout ? plannedPage(page) : await elkPage(page));
    } catch (e) {
      out.push({ key: page.key, error: String((e && e.stack) || e) });
    }
  }
  window.ERD_RESULT = out;
})();
