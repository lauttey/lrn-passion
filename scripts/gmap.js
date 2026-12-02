/* ==========================================================================
   Delivery pin on Google Maps, limited to Pampanga.
   With a key (window.APP.mapsKey): a map with a draggable pin and place search; the pin's address is looked up
   and must be in Pampanga. Without a key, or when Google refuses the key: a town drop-down and the address field
   (the town's center is used).
   The key's Google Cloud project needs: Maps JavaScript API, Geocoding API and Places API (New).
   Place search uses PlaceAutocompleteElement (Places API (New)); projects made after March 2025 can't use the old
   places.Autocomplete, which is only used when the new element isn't there.
   Gmap.mount({ mapEl, searchEl, statusEl, fallbackEl, cityEl, addressEl, center, places, onChange })
   ========================================================================== */
(function () {
  "use strict";
  let loading = null;
  const BOX = { south: 14.78, north: 15.33, west: 120.40, east: 120.95 };

  let authFailed = null;   // set when Google rejects the key (wrong key, API not enabled, or this site not allowed)
  window.gm_authFailure = () => { if (authFailed) authFailed(); };

  function load(key) {
    if (window.google && window.google.maps && window.google.maps.Map) return Promise.resolve();
    if (loading) return loading;
    loading = new Promise((resolve, reject) => {
      window.__passionMapsReady = resolve;
      const s = document.createElement("script");
      s.src = "https://maps.googleapis.com/maps/api/js?key=" + encodeURIComponent(key) + "&v=weekly&libraries=places,geocoding&region=PH&language=en&loading=async&callback=__passionMapsReady";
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

    let fellBack = false;
    authFailed = () => {
      if (fellBack) return;
      fellBack = true;
      fallback("Google Maps didn't accept this site's key (check the key, its allowed websites and the enabled APIs).");
    };

    load(window.APP.mapsKey).then(async () => {
      if (fellBack) return;
      if (window.google.maps.importLibrary) {
        await Promise.all(["maps", "marker", "places", "geocoding"].map((l) => window.google.maps.importLibrary(l)));
      }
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
        }).catch((err) => {
          // Google refused the address lookup (for example a Maps Demo Key without the Geocoder, or a quota):
          // fall back to the Pampanga box the server also checks, and the nearest town in the list
          if (err && /REQUEST_DENIED|OVER_QUERY_LIMIT|OVER_DAILY_LIMIT/.test(String(err.code || err.message || err))) {
            boxCheck(pos);
          } else {
            state.ok = false; state.why = "Couldn't check that spot. Try moving the pin.";
            status(state.why, "bad"); emit();
          }
        });
      };
      // pin check without the address lookup: inside the Pampanga box, town = the nearest one in the list
      const boxCheck = (pos) => {
        const lat = pos.lat(), lng = pos.lng();
        const inside = lat >= BOX.south && lat <= BOX.north && lng >= BOX.west && lng <= BOX.east;
        let best = "", dist = Infinity;
        Object.keys(o.places).forEach((c) => {
          const d = Math.pow(o.places[c][0] - lat, 2) + Math.pow(o.places[c][1] - lng, 2);
          if (d < dist) { dist = d; best = c; }
        });
        state.city = inside ? best : "";
        state.ok = inside;
        state.why = inside ? "" : "That spot is outside Pampanga. We only deliver within Pampanga.";
        state.address = o.addressEl.value.trim();
        status(inside ? "Pin is near " + best + ". Type the street and landmark in the address box." : state.why, inside ? "ok" : "bad");
        emit();
      };
      marker.addListener("dragend", () => check(marker.getPosition()));
      map.addListener("click", (e) => { marker.setPosition(e.latLng); check(e.latLng); });
      // jump the pin to a searched place
      const goTo = (loc, address) => {
        map.panTo(loc); map.setZoom(16);
        marker.setPosition(loc);
        if (address) o.addressEl.value = address.replace(/, Philippines$/, "");
        check(marker.getPosition());
      };
      if (o.searchEl && g.places && g.places.PlaceAutocompleteElement) {
        // new search box (Places API (New)): replaces the plain input, limited to the Pampanga box
        const ac = new g.places.PlaceAutocompleteElement({ includedRegionCodes: ["ph"], locationRestriction: BOX });
        ac.className = "gmap-search";
        ac.id = o.searchEl.id;
        if (o.searchEl.placeholder) ac.setAttribute("placeholder", o.searchEl.placeholder);
        ac.setAttribute("aria-label", o.searchEl.placeholder || "Search a place");
        o.searchEl.replaceWith(ac);
        ac.addEventListener("gmp-select", async ({ placePrediction }) => {
          try {
            const place = placePrediction.toPlace();
            await place.fetchFields({ fields: ["location", "formattedAddress"] });
            if (place.location) goTo(place.location, place.formattedAddress);
          } catch (e) { status("Couldn't open that place. Drag the pin instead.", "bad"); }
        });
        ac.addEventListener("gmp-error", () => status("Place search isn't working (is Places API (New) enabled for the key?). You can still drag the pin.", "bad"));
      } else if (o.searchEl && g.places && g.places.Autocomplete) {
        // older projects only
        const ac = new g.places.Autocomplete(o.searchEl, { componentRestrictions: { country: "ph" }, bounds: BOX, strictBounds: true, fields: ["geometry", "formatted_address"] });
        ac.addListener("place_changed", () => {
          const pl = ac.getPlace();
          if (pl.geometry) goTo(pl.geometry.location, pl.formatted_address);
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
