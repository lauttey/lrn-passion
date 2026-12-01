/* ==========================================================================
   La Rose Noire compound map (aerial photo). Click a building to zoom in and see its rooms as pins;
   pick a room. The Building and Room drop-downs stay in step with the map both ways.
   LrnMap.mount(root, buildings, { building, room, onPick })
   ========================================================================== */
(function () {
  "use strict";
  const W = 1500, H = 1000;
  const NS = "http://www.w3.org/2000/svg";

  function mount(root, buildings, opts) {
    opts = opts || {};
    const svg = root.querySelector("[data-lrn-svg]");
    const pinsLayer = svg.querySelector("[data-lrn-pins]");
    const dim = svg.querySelector("[data-lrn-dim]");
    const bSel = root.querySelector("[data-lrn-building]") || document.querySelector(opts.buildingSelect || "[data-lrn-building]");
    const rSel = root.querySelector("[data-lrn-room]") || document.querySelector(opts.roomSelect || "[data-lrn-room]");
    const picked = root.querySelector("[data-lrn-picked]");
    const mapBox = svg.parentElement;
    const byId = {};
    buildings.forEach((b) => { byId[b.id] = b; });
    let cur = { building: null, room: null };
    let anim = null;

    // overlay: hint + back button
    const bar = document.createElement("div");
    bar.className = "lrnmap-bar";
    bar.innerHTML = "<span class='lrnmap-hint' data-hint>Tap a building to see its rooms</span><button type='button' class='lrnmap-back' data-back hidden>" + App.icon("chevron-left") + "All buildings</button>";
    mapBox.appendChild(bar);
    const hint = bar.querySelector("[data-hint]");
    const back = bar.querySelector("[data-back]");

    const rectOf = (b) => ({ x: b.x / 100 * W, y: b.y / 100 * H, w: b.w / 100 * W, h: b.h / 100 * H });
    const setView = (vb) => svg.setAttribute("viewBox", vb.map((n) => n.toFixed(1)).join(" "));
    const viewOf = () => svg.getAttribute("viewBox").split(/\s+/).map(Number);
    const animateTo = (target) => {
      cancelAnimationFrame(anim);
      const from = viewOf();
      const t0 = performance.now();
      const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      const step = (t) => {
        const k = reduce ? 1 : Math.min(1, (t - t0) / 380);
        const e = 1 - Math.pow(1 - k, 3);
        setView(from.map((v, i) => v + (target[i] - v) * e));
        if (k < 1) anim = requestAnimationFrame(step);
      };
      anim = requestAnimationFrame(step);
    };
    // the view a building zooms to (whole map when none)
    const viewFor = (b) => {
      if (!b) return [0, 0, W, H];
      const r = rectOf(b);
      const pad = Math.max(r.w, r.h) * 0.16;
      let w = r.w + pad * 2, h = r.h + pad * 2;
      if (w / h > W / H) h = w * H / W; else w = h * W / H;
      return [r.x + r.w / 2 - w / 2, r.y + r.h / 2 - h / 2, w, h];
    };
    const zoomTo = (b) => {
      if (!b) { animateTo([0, 0, W, H]); return; }
      const r = rectOf(b);
      const pad = Math.max(r.w, r.h) * 0.16;
      let w = r.w + pad * 2, h = r.h + pad * 2;
      // keep the map's shape
      if (w / h > W / H) h = w * H / W; else w = h * W / H;
      animateTo([r.x + r.w / 2 - w / 2, r.y + r.h / 2 - h / 2, w, h]);
    };

    const drawPins = (b) => {
      pinsLayer.innerHTML = "";
      if (!b) return;
      const r = rectOf(b);
      const scale = viewFor(b)[2] / Math.max(280, svg.getBoundingClientRect().width || 600);
      b.rooms.forEach((room) => {
        const g = document.createElementNS(NS, "g");
        g.setAttribute("class", "room-pin" + (cur.room === room.id ? " is-picked" : ""));
        g.setAttribute("tabindex", "0");
        g.setAttribute("role", "button");
        g.setAttribute("aria-label", room.name + ", " + room.floor);
        g.dataset.room = room.id;
        const cx = r.x + room.x / 100 * r.w, cy = r.y + room.y / 100 * r.h;
        const c = document.createElementNS(NS, "circle");
        c.setAttribute("cx", cx); c.setAttribute("cy", cy); c.setAttribute("r", 9 * scale + 3);
        c.setAttribute("stroke-width", 2.4 * scale + 1);
        const t = document.createElementNS(NS, "text");
        t.setAttribute("x", cx); t.setAttribute("y", cy - (12 * scale + 6)); t.setAttribute("text-anchor", "middle");
        t.setAttribute("font-size", 12.5 * scale);
        t.setAttribute("stroke-width", 3 * scale);
        t.textContent = room.name;
        const title = document.createElementNS(NS, "title");
        title.textContent = room.name + " · " + room.floor + " · " + room.code;
        g.appendChild(title); g.appendChild(c); g.appendChild(t);
        const pick = () => selectRoom(room.id, true);
        g.addEventListener("click", (e) => { e.stopPropagation(); pick(); });
        g.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); pick(); } });
        pinsLayer.appendChild(g);
        g._label = t; g._cy = cy; g._gap = 12 * scale + 6;
      });
      // keep labels apart: try above the pin, then below; if both collide, show it only on hover
      const placed = [];
      const hit = (a, b) => a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height && b.y < a.y + a.height;
      Array.from(pinsLayer.querySelectorAll(".room-pin")).forEach((g) => {
        const t = g._label;
        let box = t.getBBox();
        if (placed.some((p) => hit(p, box))) {
          t.setAttribute("y", g._cy + g._gap + box.height * 0.7);
          box = t.getBBox();
          if (placed.some((p) => hit(p, box))) { t.classList.add("is-tight"); return; }
        }
        placed.push(box);
      });
    };

    const fillRooms = (b) => {
      if (!rSel) return;
      rSel.innerHTML = b ? "<option value=''>Choose a room…</option>" + b.rooms.map((r) => "<option value='" + r.id + "'>" + App.esc(r.name + " · " + r.floor) + "</option>").join("")
        : "<option value=''>Choose the building first</option>";
      rSel.disabled = !b;
    };

    const paint = () => {
      let hole = "";
      svg.querySelectorAll(".bld").forEach((g) => {
        const on = Number(g.dataset.building) === cur.building;
        g.classList.toggle("is-picked", on);
        g.classList.toggle("is-other", !!cur.building && !on);
        if (on) hole = "M" + g.dataset.points.trim().split(/\s+/).join(" L") + " Z";
      });
      // darken the photo around the chosen building
      if (dim) dim.setAttribute("d", cur.building ? "M0,0 H" + W + " V" + H + " H0 Z " + hole : "");
      mapBox.classList.toggle("is-zoomed", !!cur.building);
      pinsLayer.querySelectorAll(".room-pin").forEach((g) => g.classList.toggle("is-picked", Number(g.dataset.room) === cur.room));
      const b = byId[cur.building];
      const room = b ? b.rooms.find((r) => r.id === cur.room) : null;
      hint.textContent = !b ? "Tap a building to see its rooms" : (room ? b.name + " · " + room.name + " picked" : b.name + ": tap a pin to choose the room");
      back.hidden = !b;
      if (picked) {
        picked.hidden = !room;
        if (room) picked.innerHTML = App.icon("pin") + "<span>" + App.esc(b.name + " · " + room.name + " (" + room.floor + ")") + "</span>";
      }
      if (bSel) bSel.value = cur.building || "";
      if (rSel && b) rSel.value = cur.room || "";
    };

    function selectBuilding(id, fromUser) {
      id = Number(id) || null;
      if (id !== cur.building) cur.room = null;
      cur.building = id;
      const b = byId[id];
      fillRooms(b);
      drawPins(b);
      zoomTo(b);
      paint();
      if (fromUser && opts.onPick) opts.onPick(null, b || null);
    }
    function selectRoom(id, fromUser) {
      id = Number(id) || null;
      cur.room = id;
      paint();
      const b = byId[cur.building];
      const room = b && id ? b.rooms.find((r) => r.id === id) : null;
      if (opts.onPick) opts.onPick(room, b || null);
      if (fromUser && room && rSel) rSel.value = String(room.id);
    }

    svg.querySelectorAll(".bld").forEach((g) => {
      const go = () => selectBuilding(g.dataset.building, true);
      g.addEventListener("click", go);
      g.addEventListener("keydown", (e) => { if (e.key === "Enter" || e.key === " ") { e.preventDefault(); go(); } });
    });
    back.addEventListener("click", () => selectBuilding(null, true));
    if (bSel) bSel.addEventListener("change", () => selectBuilding(bSel.value, true));
    if (rSel) rSel.addEventListener("change", () => selectRoom(rSel.value, true));

    if (opts.building) { selectBuilding(opts.building); if (opts.room) selectRoom(opts.room); }
    return {
      get: () => {
        const b = byId[cur.building];
        return { building: b || null, room: b ? b.rooms.find((r) => r.id === cur.room) || null : null };
      },
      selectBuilding, selectRoom,
    };
  }
  window.LrnMap = { mount };
})();
