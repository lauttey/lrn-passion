/* ==========================================================================
   Delivery pin on Google Maps, limited to Pampanga.
   With a key (window.APP.mapsKey): a map with a draggable pin and place search; the pin's address is looked up
   and must be in Pampanga. Without a key: a town drop-down and the address field (the town's center is used).
   Gmap.mount({ mapEl, searchEl, statusEl, fallbackEl, cityEl, addressEl, center, places, onChange })
   ========================================================================== */
(function () {
  "use strict";
  let loading = null;
  const BOX = { south: 14.78, north: 15.33, west: 120.40, east: 120.95 };

  function load(key) {
    if (window.google && window.google.maps) return Promise.resolve();
    if (loading) return loading;
    loading = new Promise((resolve, reject) => {
      window.__passionMapsReady = resolve;
      const s = document.createElement("script");
      s.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(key) + "&libraries=places&region=PH&callback=__passionMapsReady";
      s.async = true;
      s.onerror = () => reject(new Error("Google Maps could not load. Check the API key and your internet connection."));
      document.head.appendChild(s);
    });
    return loading;
  }

  const norm = (s) => String(s || "").toLowerCase().replace(/^city of /, "").replace(/ city$/, "").trim();

  function mount(o) {
    const state = { lat: null, lng: null, city: "", address: "", ok: false, why: "" };
    const emit = () => o.onChange && o.onChange(Object.assign({}, state));
    const status = (text, tone) => { if (o.statusEl) { o.statusEl.textContent = text; o.statusEl.className = "map-status " + (tone || ""); } };
    const matchCity = (name) => Object.keys(o.places).find((c) => norm(c) === norm(name)) || "";

    function fallback(reason) {
      if (o.mapEl) o.mapEl.closest("[data-gmap-wrap]").hidden = true;
      o.fallbackEl.hidden = false;
      if (reason) o.fallbackEl.querySelector(".notice span").textContent = reason + " Choose the town and type the address instead.";
      const apply = () => {
        const c = o.cityEl.value;
        state.city = c;
        state.address = o.addressEl.value.trim();
        if (c && o.places[c]) { state.lat = o.places[c][0]; state.lng = o.places[c][1]; state.ok = true; state.why = ""; }
        else { state.lat = state.lng = null; state.ok = false; state.why = "Choose the town in Pampanga."; }
        emit();
      };
      o.cityEl.addEventListener("change", apply);
      o.addressEl.addEventListener("input", apply);
      apply();
    }

    if (!window.APP.mapsKey) { fallback(); return { state: () => state }; }

    load(window.APP.mapsKey).then(() => {
      const g = window.google.maps;
      const center = { lat: o.center[0], lng: o.center[1] };
      const map = new g.Map(o.mapEl, {
        center, zoom: 12, mapTypeControl: false, streetViewControl: false, fullscreenControl: false, clickableIcons: false,
        restriction: { latLngBounds: { south: BOX.south - 0.25, north: BOX.north + 0.25, west: BOX.west - 0.3, east: BOX.east + 0.3 }, strictBounds: false },
      });
      const marker = new g.Marker({ position: center, map, draggable: true, title: "Delivery spot" });
      const geocoder = new g.Geocoder();
      const check = (pos) => {
        state.lat = pos.lat(); state.lng = pos.lng();
        status("Checking the address…");
        geocoder.geocode({ location: pos }).then(({ results }) => {
          const first = results[0];
          let inPampanga = false;
          let city = "";
          results.forEach((r) => r.address_components.forEach((c) => {
            if (c.types.includes("administrative_area_level_2") && /pampanga/i.test(c.long_name)) inPampanga = true;
            if (c.types.includes("locality") && !city) city = matchCity(c.long_name);
          }));
          if (city) inPampanga = true;   // Angeles City is listed apart from the province but sits inside Pampanga
          state.city = city;
          state.ok = inPampanga;
          state.why = inPampanga ? "" : "That spot is outside Pampanga. We only deliver within Pampanga.";
          if (first && inPampanga && !o.addressEl.value.trim()) o.addressEl.value = first.formatted_address.replace(/, Philippines$/, "");
          state.address = o.addressEl.value.trim();
          status(inPampanga ? "Pin is in " + (city || "Pampanga") + ". Drag it to the exact spot." : state.why, inPampanga ? "ok" : "bad");
          emit();
        }).catch(() => {
          state.ok = false; state.why = "Couldn't check that spot. Try moving the pin.";
          status(state.why, "bad"); emit();
        });
      };
      marker.addListener("dragend", () => check(marker.getPosition()));
      map.addListener("click", (e) => { marker.setPosition(e.latLng); check(e.latLng); });
      if (o.searchEl && g.places) {
        const ac = new g.places.Autocomplete(o.searchEl, { componentRestrictions: { country: "ph" }, bounds: BOX, strictBounds: true, fields: ["geometry", "formatted_address", "address_components"] });
        ac.addListener("place_changed", () => {
          const pl = ac.getPlace();
          if (!pl.geometry) return;
          map.panTo(pl.geometry.location); map.setZoom(16);
          marker.setPosition(pl.geometry.location);
          o.addressEl.value = (pl.formatted_address || "").replace(/, Philippines$/, "");
          check(pl.geometry.location);
        });
      }
      o.addressEl.addEventListener("input", () => { state.address = o.addressEl.value.trim(); emit(); });
      status("Drag the pin or search for your place.");
      check(marker.getPosition());
    }).catch((err) => fallback(err.message));

    return { state: () => state };
  }
  window.Gmap = { mount };
})();
