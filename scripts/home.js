/* Home page: the carousel (autoplay per slide, dots with progress, arrows, swipe, videos play only when shown). */
(function () {
  "use strict";
  const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
  document.querySelectorAll("[data-carousel]").forEach((root) => {
    const slides = Array.from(root.querySelectorAll(".slide"));
    const dots = Array.from(root.querySelectorAll("[data-car-go]"));
    if (!slides.length) return;
    let i = 0;
    let timer = null;
    let paused = false;
    const auto = root.dataset.autoplay === "1" && !reduce && slides.length > 1;

    const show = (n) => {
      i = (n + slides.length) % slides.length;
      slides.forEach((s, k) => {
        const on = k === i;
        s.classList.toggle("is-active", on);
        s.setAttribute("aria-hidden", on ? "false" : "true");
        const v = s.querySelector("video");
        if (v) { if (on) { v.play().catch(() => {}); } else { v.pause(); } }
      });
      dots.forEach((d, k) => {
        d.classList.toggle("is-active", k === i);
        d.style.setProperty("--dur", (Number(slides[i].dataset.duration) || 6) + "s");
        // restart the progress bar
        const bar = d.querySelector("span");
        if (bar && k === i) { d.classList.remove("is-active"); void bar.offsetWidth; d.classList.add("is-active"); }
      });
      schedule();
    };
    const schedule = () => {
      clearTimeout(timer);
      if (!auto || paused) return;
      timer = setTimeout(() => show(i + 1), (Number(slides[i].dataset.duration) || 6) * 1000);
    };
    const pause = (p) => { paused = p; root.classList.toggle("is-paused", p); if (!p) schedule(); else clearTimeout(timer); };

    root.querySelectorAll("[data-car-next]").forEach((b) => b.addEventListener("click", () => show(i + 1)));
    root.querySelectorAll("[data-car-prev]").forEach((b) => b.addEventListener("click", () => show(i - 1)));
    dots.forEach((d) => d.addEventListener("click", () => show(Number(d.dataset.carGo))));
    root.addEventListener("mouseenter", () => pause(true));
    root.addEventListener("mouseleave", () => pause(false));
    root.addEventListener("focusin", () => pause(true));
    root.addEventListener("focusout", () => pause(false));
    document.addEventListener("visibilitychange", () => pause(document.hidden));
    let x0 = null;
    root.addEventListener("touchstart", (e) => { x0 = e.touches[0].clientX; }, { passive: true });
    root.addEventListener("touchend", (e) => {
      if (x0 === null) return;
      const dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) show(i + (dx < 0 ? 1 : -1));
      x0 = null;
    });
    root.addEventListener("keydown", (e) => {
      if (e.key === "ArrowRight") show(i + 1);
      if (e.key === "ArrowLeft") show(i - 1);
    });
    show(0);
  });

  // ---------- calendar section: switch months ----------
  document.querySelectorAll("[data-cal]").forEach((cal) => {
    cal.addEventListener("click", (e) => {
      const b = e.target.closest("[data-cal-go]");
      if (!b || b.disabled) return;
      const to = b.dataset.calGo;
      cal.querySelectorAll("[data-cal-month]").forEach((m) => { m.hidden = m.dataset.calMonth !== to; });
      const btn = cal.querySelector("[data-cal-month='" + to + "'] [data-cal-go]:not([disabled])");
      if (btn) btn.focus();
    });
  });
})();
