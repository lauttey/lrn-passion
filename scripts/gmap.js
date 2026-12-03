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

      // ---- street and barangay for the pin (fills the address box every time the pin moves) ----
      // 1) Google's Geocoder; 2) Places (New) nearby search, for keys without the Geocoder (e.g. the Maps Demo Key);
      // 3) OpenStreetMap (Nominatim), free and keyless. Whatever answers first fills "street, Brgy. …".
      let lastAuto = "";
      const fillAddress = (street, brgy) => {
        const parts = [];
        if (street) parts.push(street);
        if (brgy) parts.push(/^(brgy|barangay)\b/i.test(brgy) ? brgy : "Brgy. " + brgy);
        const text = parts.join(", ");
        if (!text) return false;
        // keep a house number the customer already typed in front of the same street
        const typed = o.addressEl.value.trim();
        const num = typed && typed !== lastAuto ? (typed.match(/^\s*(\d+[A-Za-z-]*|blk\.?\s*\d+[^,]*|lot\s*\d+[^,]*)\s+/i) || [])[1] : "";
        o.addressEl.value = (num && !text.startsWith(num) ? num + " " : "") + text;
        lastAuto = o.addressEl.value;
        o.addressEl.dispatchEvent(new Event("input", { bubbles: true }));
        return true;
      };
      const fromComponents = (comps) => {
        let street = "", route = "", brgy = "", num = "";
        (comps || []).forEach((c) => {
          const t = c.types || [], name = c.long_name || c.longText || "";
          if (t.includes("street_number")) num = name;
          if (t.includes("route") && !route) route = name;
          if (!brgy && (t.includes("sublocality_level_1") || t.includes("sublocality") || t.includes("neighborhood") || t.includes("administrative_area_level_5"))) brgy = name;
        });
        street = [num, route].filter(Boolean).join(" ").replace(/^Unnamed Road$/i, "");
        return { street, brgy };
      };
      const placesNearby = async (lat, lng) => {
        if (!g.places || !g.places.Place || !g.places.Place.searchNearby) return null;
        const { places } = await g.places.Place.searchNearby({
          locationRestriction: { center: { lat, lng }, radius: 120 }, maxResultCount: 5,
          fields: ["addressComponents", "formattedAddress"], rankPreference: g.places.SearchNearbyRankPreference ? g.places.SearchNearbyRankPreference.DISTANCE : undefined,
        });
        for (const pl of places || []) {
          const r = fromComponents((pl.addressComponents || []).map((c) => ({ types: c.types, long_name: c.longText })));
          if (r.street || r.brgy) return r;
        }
        return null;
      };
      const osm = async (lat, lng) => {
        const res = await fetch("https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=en&lat=" + lat + "&lon=" + lng);
        if (!res.ok) return null;
        const a = (await res.json()).address || {};
        return { street: [a.house_number, a.road || a.pedestrian || a.residential].filter(Boolean).join(" "),
          brgy: a.village || a.quarter || a.suburb || a.neighbourhood || a.hamlet || a.city_district || "" };
      };
      let lookupId = 0;
      const lookupAddress = async (lat, lng, googleComps) => {
        const id = ++lookupId;
        let r = googleComps ? fromComponents(googleComps) : null;
        if (!r || !r.brgy || !r.street) {
          for (const src of [placesNearby, osm]) {
            try {
              const x = await src(lat, lng);
              if (x) r = { street: (r && r.street) || x.street, brgy: (r && r.brgy) || x.brgy };
            } catch (e) { /* that source is not available: try the next */ }
            if (r && r.street && r.brgy) break;
          }
        }
        if (id !== lookupId) return;   // the pin moved again meanwhile
        if (r && fillAddress(r.street, r.brgy)) {
          status((state.ok ? "Pin is in " + (state.city || "Pampanga") + ". " : "") + "We filled in the street and barangay: add your house number if it's missing.", state.ok ? "ok" : "bad");
        }
      };
      const check = (pos, fill = true) => {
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
          state.address = o.addressEl.value.trim();
          status(inPampanga ? "Pin is in " + (city || "Pampanga") + ". Drag it to the exact spot." : state.why, inPampanga ? "ok" : "bad");
          emit();
          if (inPampanga && fill) lookupAddress(state.lat, state.lng, [].concat(...results.slice(0, 3).map((r) => r.address_components)));
        }).catch((err) => {
          // Google refused the address lookup (for example a Maps Demo Key without the Geocoder, or a quota):
          // fall back to the Pampanga box the server also checks, and the nearest town in the list
          if (err && /REQUEST_DENIED|OVER_QUERY_LIMIT|OVER_DAILY_LIMIT/.test(String(err.code || err.message || err))) {
            boxCheck(pos, fill);
          } else {
            state.ok = false; state.why = "Couldn't check that spot. Try moving the pin.";
            status(state.why, "bad"); emit();
          }
        });
      };
      // pin check without the address lookup: inside the Pampanga box, town = the nearest one in the list
      const boxCheck = (pos, fill = true) => {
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
        status(inside ? "Pin is near " + best + "." + (fill ? " Looking up the street…" : " Drag it to your spot.") : state.why, inside ? "ok" : "bad");
        emit();
        if (inside && fill) lookupAddress(lat, lng, null);
      };
      marker.addListener("dragend", () => check(marker.getPosition()));
      map.addListener("click", (e) => { marker.setPosition(e.latLng); check(e.latLng); });
      // jump the pin to a searched place
      const goTo = (loc) => {
        map.panTo(loc); map.setZoom(17);
        marker.setPosition(loc);
        check(marker.getPosition());   // fills the street and barangay of the spot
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
      check(marker.getPosition(), false);   // the starting spot: check it, but leave the address box for the customer
    }).catch((err) => fallback(err.message));

    return { state: () => state };
  }
  window.Gmap = { mount };
})();
