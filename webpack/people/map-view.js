/**
 * map-view.js — Congregation map powered by Leaflet + OpenStreetMap
 *
 * Reads window.CRM.mapConfig (set by people/views/map-view.php) and
 * fetches family/person data from GET /api/map/families[?groupId=N].
 *
 * Leaflet comes from webpack/leaflet-global.js. No Google Maps API key required.
 */

import { confirmAction } from "../common/confirm-action";
import L from "../leaflet-global";

// Resolve i18next lazily on every call — this module can load before the
// global i18next is ready, so capturing t at module load would freeze it to a
// no-op that also drops the interpolation values.
const t = (key, opts) => (window.i18next ? window.i18next.t(key, opts) : key);

// Fired after a bulk geocode adds coordinates to families. The map block (when
// present) listens for this and repaints its markers in place — no page reload.
const FAMILY_DATA_CHANGED = "crm:familydata-changed";

// ---------------------------------------------------------------------------
// "Update All Coordinates" handler
// Registered at the top level (outside the cfg/#map guard) so the button
// in the page header always works, even when the church has no location set.
// ---------------------------------------------------------------------------
const geocodeAllBtn = document.getElementById("geocodeAllBtn");
if (geocodeAllBtn) {
  const resultsContainer = document.getElementById("geocodeAllResults");

  const reasonLabel = (reason) => {
    if (reason === "incomplete_address") {
      return t("Address is incomplete (missing city, state, and ZIP)");
    }
    if (reason === "no_result") {
      return t("No match found — check the street address, city, and ZIP");
    }
    if (reason === "unavailable") {
      return t("The geocoding service did not answer — try again later");
    }
    return t("A geocoding error occurred — try again later");
  };

  // Persistent "working" panel shown near the results area for the whole run,
  // so the user has a visible signal beyond the small header-button spinner.
  const showWorkingPanel = () => {
    if (!resultsContainer) return;
    resultsContainer.innerHTML = "";

    const panel = document.createElement("div");
    panel.className = "alert alert-info d-flex align-items-center mb-0";
    panel.setAttribute("role", "status");

    const spinner = document.createElement("span");
    spinner.className = "spinner-border spinner-border-sm me-2";
    spinner.setAttribute("aria-hidden", "true");
    panel.appendChild(spinner);

    const text = document.createElement("span");
    text.setAttribute("data-geocode-progress", "");
    text.textContent = t("Geocoding families… this can take a few minutes. You can keep this page open.");
    panel.appendChild(text);

    resultsContainer.appendChild(panel);
  };

  const clearResultsPanel = () => {
    if (resultsContainer) {
      resultsContainer.innerHTML = "";
    }
  };

  // Build one failure row: family name (links to the editor) with the address
  // on a muted second line and an edit affordance on the right. Kept compact so
  // long lists stay scannable.
  const buildFailureRow = (f) => {
    const row = document.createElement("a");
    // editUrl is fully server-constructed (/FamilyEditor.php?FamilyID=<int>)
    // with no user-injectable components — assign directly as a URL property.
    row.href = f.editUrl;
    // Open in a new tab so the admin keeps the failure list while fixing addresses.
    row.target = "_blank";
    row.rel = "noopener";
    row.className =
      "list-group-item list-group-item-action bg-transparent border-0 border-top px-0 py-2 " +
      "d-flex align-items-center gap-2";

    const textCol = document.createElement("div");
    textCol.className = "flex-fill min-w-0";

    const name = document.createElement("div");
    name.className = "fw-medium";
    name.textContent = f.name || t("Unknown family");
    textCol.appendChild(name);

    const addr = document.createElement("div");
    addr.className = "text-secondary small text-truncate";
    addr.textContent = f.address || t("No address on file");
    textCol.appendChild(addr);

    row.appendChild(textCol);

    const editIcon = document.createElement("i");
    editIcon.className = "fa-solid fa-pen-to-square text-secondary flex-shrink-0";
    editIcon.setAttribute("aria-hidden", "true");
    row.appendChild(editIcon);

    return row;
  };

  const renderFailurePanel = (data) => {
    if (!resultsContainer) return;
    resultsContainer.innerHTML = "";

    if (!(data.failed > 0 && Array.isArray(data.failures) && data.failures.length > 0)) {
      return;
    }

    // Tabler styles .alert as display:flex, so all rich content must live in a
    // single flex child (the ".d-flex > icon + body" pattern used across the app).
    const alertEl = document.createElement("div");
    alertEl.className = "alert alert-warning alert-dismissible mb-0";
    alertEl.setAttribute("role", "alert");

    const flex = document.createElement("div");
    flex.className = "d-flex";
    alertEl.appendChild(flex);

    const iconWrap = document.createElement("div");
    const icon = document.createElement("i");
    icon.className = "fa-solid fa-triangle-exclamation fs-3 me-2";
    iconWrap.appendChild(icon);
    flex.appendChild(iconWrap);

    const body = document.createElement("div");
    body.className = "flex-fill";
    flex.appendChild(body);

    const title = document.createElement("h4");
    title.className = "alert-title mb-1";
    title.textContent = t(`Families that could not be geocoded: {{total}}`, { total: data.failed });
    body.appendChild(title);

    const hint = document.createElement("div");
    hint.className = "text-secondary small mb-2";
    hint.textContent = t("Open a family to fix its address, then run this again.");
    body.appendChild(hint);

    // Group failures by reason so the explanation appears once per reason
    // instead of being repeated on every row.
    const byReason = new Map();
    for (const f of data.failures) {
      if (!byReason.has(f.reason)) {
        byReason.set(f.reason, []);
      }
      byReason.get(f.reason).push(f);
    }

    // Scroll the whole failure list once it gets long, so the panel never
    // pushes the map far down the page regardless of how many families failed.
    // The border + rounding make the scroll region obvious.
    const scroller = document.createElement("div");
    const isScrolling = data.failures.length > 6;
    if (isScrolling) {
      scroller.className = "border rounded px-2 py-1 mt-1 map-failures-scroll";
    }
    body.appendChild(scroller);

    const showReasonHeadings = byReason.size > 1;
    for (const [reason, families] of byReason) {
      if (showReasonHeadings) {
        const reasonEl = document.createElement("div");
        reasonEl.className = "text-secondary text-uppercase fw-bold small mt-2 mb-1";
        reasonEl.textContent = reasonLabel(reason);
        scroller.appendChild(reasonEl);
      } else {
        // Single reason — state it once, plainly, above the list.
        const reasonEl = document.createElement("div");
        reasonEl.className = "fw-medium mb-1";
        reasonEl.textContent = reasonLabel(reason);
        body.insertBefore(reasonEl, scroller);
      }

      const list = document.createElement("div");
      list.className = "list-group list-group-flush";
      for (const f of families) {
        list.appendChild(buildFailureRow(f));
      }
      scroller.appendChild(list);
    }

    if (data.failuresTruncated) {
      const more = document.createElement("div");
      more.className = "text-secondary small mt-2";
      more.textContent = t(`Not listed here: {{total}} more`, {
        total: data.failed - data.failures.length,
      });
      body.appendChild(more);
    }

    // CSP-safe dismiss button (Bootstrap data-bs-dismiss, no onclick)
    const closeBtn = document.createElement("button");
    closeBtn.type = "button";
    closeBtn.className = "btn-close";
    closeBtn.setAttribute("data-bs-dismiss", "alert");
    closeBtn.setAttribute("aria-label", t("Close"));
    alertEl.appendChild(closeBtn);

    resultsContainer.appendChild(alertEl);
    resultsContainer.scrollIntoView({ behavior: "smooth", block: "nearest" });
  };

  // Progress text inside the working panel, updated after every batch.
  const setWorkingText = (text) => {
    const el = resultsContainer ? resultsContainer.querySelector("[data-geocode-progress]") : null;
    if (el) el.textContent = text;
  };

  // Runs the whole job from one click. The server processes 50 families per
  // call in a fixed (ID) order; families it could not resolve keep their empty
  // coordinates, so without an offset the next call would re-query the same
  // failures at the front of the list and never reach the rest (#9846). Each
  // call therefore skips the number of families that already failed in this
  // run, and the loop stops once nothing but known failures is left.
  const runAllBatches = (acc) =>
    fetch(`${window.CRM.root}/api/map/geocode-all`, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ skip: acc.failed }),
    })
      .then((res) => {
        if (!res.ok) {
          // The error body is JSON from the API, but a gateway or PHP fatal page
          // is not — fall back to the status text instead of a JSON parse error.
          return res
            .json()
            .catch(() => ({}))
            .then((body) => {
              throw new Error(body.message || res.statusText || String(res.status));
            });
        }
        return res.json();
      })
      .then((data) => {
        if (acc.total === null) acc.total = data.total;
        acc.geocoded += data.geocoded;
        acc.failed += data.failed;
        acc.remaining = data.remaining;
        if (Array.isArray(data.failures)) acc.failures.push(...data.failures);
        acc.failuresTruncated = acc.failuresTruncated || data.failuresTruncated;

        if (data.geocoded > 0) {
          document.dispatchEvent(new CustomEvent(FAMILY_DATA_CHANGED));
        }

        setWorkingText(
          t(`Geocoding families… {{done}} of {{total}} processed, {{geocoded}} located.`, {
            done: acc.geocoded + acc.failed,
            total: acc.total,
            geocoded: acc.geocoded,
          }),
        );

        // More families beyond the known failures, and this batch made progress?
        // (processed === 0 means the offset reached the end — never loop on that.)
        if (data.remaining > acc.failed && data.processed > 0) {
          return runAllBatches(acc);
        }
        return acc;
      });

  geocodeAllBtn.addEventListener("click", () => {
    confirmAction(
      t("Update All Family Coordinates"),
      t(
        "This finds map coordinates for every family that is missing them, using the geocoding services chosen in Map Settings. " +
          "It works through the families in batches of 50; a batch takes about a minute with one geocoding service and longer with more. " +
          "You can keep this page open while it runs. Continue?",
      ),
      () => {
        const originalHtml = geocodeAllBtn.innerHTML;
        geocodeAllBtn.disabled = true;
        geocodeAllBtn.innerHTML = `<i class="fa-solid fa-spinner fa-spin me-1"></i>${t("Geocoding…")}`;
        showWorkingPanel();

        runAllBatches({
          total: null,
          geocoded: 0,
          failed: 0,
          remaining: 0,
          failures: [],
          failuresTruncated: false,
        })
          .then((acc) => {
            geocodeAllBtn.disabled = false;

            // Refresh the button's "(N)" count so it reflects how many families
            // are still missing coordinates. originalHtml is stale — captured
            // before the run. Patch the count in place rather than rebuilding
            // so the icon/markup stay intact.
            const withoutCount = originalHtml.replace(/\s*\(\d+\)(\s*)$/, "$1");
            geocodeAllBtn.innerHTML = acc.remaining > 0 ? `${withoutCount} (${acc.remaining})` : withoutCount;
            geocodeAllBtn.dataset.missingCount = String(acc.remaining);

            // --- Summary toast --------------------------------------------
            let msg;
            let toastType;
            if (acc.total === 0) {
              msg = t("All families already have coordinates.");
              toastType = "info";
            } else if (acc.failed > 0) {
              msg = t(`Geocoded {{geocoded}} families. {{failed}} could not be resolved — see details below.`, {
                geocoded: acc.geocoded,
                failed: acc.failed,
              });
              toastType = acc.geocoded > 0 ? "success" : "warning";
            } else {
              msg = t(`Geocoded all {{geocoded}} families. The map is now up to date.`, {
                geocoded: acc.geocoded,
              });
              toastType = "success";
            }

            window.CRM.notify(msg, { type: toastType, delay: 8000 });

            // --- Failure detail panel (every batch's failures, not just the last) ---
            renderFailurePanel(acc);
          })
          .catch((err) => {
            geocodeAllBtn.disabled = false;
            geocodeAllBtn.innerHTML = originalHtml;
            clearResultsPanel();
            window.CRM.notify(t("Failed to update coordinates") + (err.message ? `: ${err.message}` : ""), {
              type: "danger",
            });
          });
      },
      { tone: "primary", confirmLabel: t("Update Coordinates"), cancelLabel: t("Cancel") },
    );
  });
}

const cfg = window.CRM.mapConfig;

if (cfg && document.getElementById("map")) {
  // -- Map init ---------------------------------------------------------------
  const map = L.map("map").setView([cfg.churchLat, cfg.churchLng], cfg.zoom);

  const mapElement = map.getContainer();
  const fullscreenClass = "people-map--fullscreen";
  const fullscreenControl = L.control({ position: "topright" });

  const isFullscreen = () =>
    document.fullscreenElement === mapElement || mapElement.classList.contains(fullscreenClass);
  const resizeMap = () => requestAnimationFrame(() => map.invalidateSize({ animate: false }));
  const setFallback = (active) => {
    mapElement.classList.toggle(fullscreenClass, active);
    document.body.classList.toggle("people-map-fullscreen-active", active);
    updateControl();
  };

  let fullscreenButton;
  let fullscreenIcon;
  const updateControl = () => {
    const active = isFullscreen();
    const label = active ? t("Exit fullscreen") || "Exit fullscreen" : t("Enter fullscreen") || "Enter fullscreen";
    fullscreenButton.setAttribute("aria-label", label);
    fullscreenButton.setAttribute("aria-pressed", String(active));
    fullscreenButton.title = label;
    fullscreenIcon.classList.toggle("fa-expand", !active);
    fullscreenIcon.classList.toggle("fa-xmark", active);
    resizeMap();
  };

  fullscreenControl.onAdd = () => {
    const container = L.DomUtil.create("div", "leaflet-bar people-map-fullscreen-control");
    fullscreenButton = L.DomUtil.create("button", "people-map-fullscreen-toggle", container);
    fullscreenButton.type = "button";
    fullscreenIcon = L.DomUtil.create("i", "fa-solid fa-expand", fullscreenButton);
    fullscreenIcon.setAttribute("aria-hidden", "true");
    L.DomEvent.disableClickPropagation(container);
    L.DomEvent.disableScrollPropagation(container);

    fullscreenButton.addEventListener("click", async () => {
      if (document.fullscreenElement === mapElement) {
        await document.exitFullscreen();
      } else if (mapElement.classList.contains(fullscreenClass)) {
        setFallback(false);
      } else if (mapElement.requestFullscreen) {
        try {
          await mapElement.requestFullscreen();
        } catch {
          setFallback(true);
        }
      } else {
        setFallback(true);
      }
    });

    updateControl();
    return container;
  };
  fullscreenControl.addTo(map);

  document.addEventListener("fullscreenchange", updateControl);
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && mapElement.classList.contains(fullscreenClass)) {
      setFallback(false);
    }
  });

  L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    maxZoom: 19,
    attribution:
      '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
  }).addTo(map);

  // Church marker using the existing church icon
  const churchIcon = L.icon({
    iconUrl: `${window.CRM.root}/skin/icons/church.png`,
    iconSize: [32, 32],
    iconAnchor: [16, 32],
    popupAnchor: [0, -34],
  });
  const churchPopup = document.createElement("strong");
  churchPopup.textContent = cfg.churchName;
  L.marker([cfg.churchLat, cfg.churchLng], { icon: churchIcon }).bindPopup(churchPopup).addTo(map);

  // -- Legend control (desktop, bottom-right) ---------------------------------
  const legendControl = L.control({ position: "bottomright" });
  legendControl.onAdd = () => document.getElementById("map-legend");
  legendControl.addTo(map);

  // -- Layers -------------------------------------------------------------
  // The map page has three switchable layers (families, people, groups); a
  // group map or the cart map has one unnamed layer built from cfg.legendItems.
  const isLayered = Array.isArray(cfg.layers) && cfg.layers.length > 0;
  const withGroupId = (url, groupId) => (groupId !== null && groupId !== undefined ? `${url}?groupId=${groupId}` : url);

  const layerDefs = isLayered
    ? cfg.layers.map((layer) => ({
        key: layer.key,
        apiUrl: layer.apiUrl,
        legendType: layer.legendType,
        legendItems: layer.legendItems || [],
      }))
    : [
        {
          key: "default",
          apiUrl: withGroupId(cfg.apiUrl, cfg.groupId),
          legendType: cfg.legendType,
          legendItems: cfg.legendItems || [],
        },
      ];

  // Layer key -> { markers: { legendId: [Leaflet marker] }, visible }
  const layerState = {};
  const layerColorMaps = {};

  for (const def of layerDefs) {
    layerState[def.key] = { markers: {}, visible: true };
    const colors = {};
    for (const item of def.legendItems) {
      colors[item.id] = item.color;
    }
    layerColorMaps[def.key] = colors;
  }

  const legendIdFor = (def, item) => {
    if (def.legendType === "roles") return item.roleId || 0;
    if (def.legendType === "groupTypes") return item.groupTypeId || 0;
    return item.classificationId || 0;
  };

  // Colours come from the server-built legend so markers always match the legend,
  // regardless of whether ids are sequential or sparse database OptionIds.
  const colorFor = (layerKey, id) => {
    const colors = layerColorMaps[layerKey] || {};
    return colors[id] || cfg.markerColors[Math.abs(id) % cfg.markerColors.length] || "#6c757d";
  };

  // Group meeting places use a rounded-square pin so they stand out from the
  // round family and person markers; the fill carries the group type colour.
  const groupIcon = (color) =>
    L.divIcon({
      className: "map-group-marker-wrap",
      html: `<span class="map-group-marker" style="--map-group-color: ${color}"><i class="fa-solid fa-users" aria-hidden="true"></i></span>`,
      iconSize: [28, 28],
      iconAnchor: [14, 14],
      popupAnchor: [0, -14],
    });

  const addMarker = (def, item) => {
    const cid = legendIdFor(def, item);
    const color = colorFor(def.key, cid);
    const marker =
      item.type === "group"
        ? L.marker([item.latitude, item.longitude], { icon: groupIcon(color) })
        : L.circleMarker([item.latitude, item.longitude], {
            radius: 8,
            color,
            fillColor: color,
            fillOpacity: 0.85,
            weight: 2,
          });

    marker.bindPopup(() => {
      let html = `<strong><a href="${item.profileUrl}">${item.salutation}</a></strong><br>${item.address}`;
      if (item.phone) {
        html += `<br><a href="tel:${encodeURIComponent(item.phone)}">${window.CRM.escapeHtml(item.phone)}</a>`;
      }
      if (item.directionsUrl) {
        html +=
          `<br><a href="${window.CRM.escapeHtml(item.directionsUrl)}" target="_blank" rel="noopener noreferrer" ` +
          'class="btn btn-sm btn-outline-primary mt-1">' +
          '<i class="fa-solid fa-diamond-turn-right me-1"></i>Get Directions</a>';
      }
      return html;
    });
    marker.addTo(map);

    if (!layerState[def.key].markers[cid]) {
      layerState[def.key].markers[cid] = [];
    }
    layerState[def.key].markers[cid].push(marker);
  };

  // -- Fetch map data from the REST API ----------------------------------------
  // Legend IDs the user has toggled off in a layer — reapplied after a marker
  // reload so a bulk geocode doesn't silently turn hidden markers back on.
  const inactiveLegendIds = (layerKey) => {
    const ids = new Set();
    for (const el of document.querySelectorAll(`.legend-item[data-layer="${layerKey}"].inactive`)) {
      ids.add(Number.parseInt(el.dataset.legendId, 10));
    }
    return ids;
  };

  const applyLayerVisibility = (layerKey) => {
    const state = layerState[layerKey];
    const hidden = inactiveLegendIds(layerKey);
    for (const cid of Object.keys(state.markers)) {
      const visible = state.visible && !hidden.has(Number.parseInt(cid, 10));
      for (const m of state.markers[cid]) {
        if (visible) {
          m.addTo(map);
        } else {
          map.removeLayer(m);
        }
      }
    }
  };

  const loadLayerMarkers = (def) => {
    // Drop existing markers of this layer (the church marker is not tracked here).
    const state = layerState[def.key];
    for (const cid of Object.keys(state.markers)) {
      for (const m of state.markers[cid]) {
        map.removeLayer(m);
      }
      delete state.markers[cid];
    }

    return fetch(def.apiUrl, { credentials: "same-origin" })
      .then((res) => {
        if (!res.ok) {
          throw new Error(`API error ${res.status}`);
        }
        return res.json();
      })
      .then((items) => {
        for (const item of items) {
          addMarker(def, item);
        }
        applyLayerVisibility(def.key);
      })
      .catch((err) => {
        console.error(`Map: failed to load ${def.key} data`, err);
      });
  };

  const loadAllMarkers = () => Promise.all(layerDefs.map(loadLayerMarkers));

  loadAllMarkers();

  // Repaint markers in place when a bulk geocode reports new coordinates.
  document.addEventListener(FAMILY_DATA_CHANGED, () => {
    loadAllMarkers();
  });

  // -- Legend item and layer interaction --------------------------------------
  // Tabler .legend buttons replace raw checkboxes; toggle .inactive (our hook) and .legend-off (Tabler styling).
  // Desktop and mobile share the same data-layer + data-legend-id so both stay in sync.
  // aria-pressed is kept in sync so screen readers report the toggled state.
  const toggleLegendItem = (item) => {
    const layerKey = item.dataset.layer;
    const legendId = Number.parseInt(item.dataset.legendId, 10);
    const isActive = !item.classList.contains("inactive");

    // Toggle all items with the same layer + legendId (desktop + mobile)
    for (const sibling of document.querySelectorAll(
      `.legend-item[data-layer="${layerKey}"][data-legend-id="${legendId}"]`,
    )) {
      sibling.classList.toggle("inactive", isActive);
      sibling.classList.toggle("legend-off", isActive);
      sibling.setAttribute("aria-pressed", isActive ? "false" : "true");
    }

    if (layerState[layerKey]) {
      applyLayerVisibility(layerKey);
    }
  };

  const toggleLayer = (chip) => {
    const layerKey = chip.dataset.layer;
    const state = layerState[layerKey];
    if (!state) return;
    state.visible = !state.visible;

    for (const sibling of document.querySelectorAll(`.layer-toggle[data-layer="${layerKey}"]`)) {
      sibling.classList.toggle("inactive", !state.visible);
      sibling.setAttribute("aria-pressed", state.visible ? "true" : "false");
    }
    for (const block of document.querySelectorAll(`.legend-layer[data-layer-block="${layerKey}"]`)) {
      block.classList.toggle("d-none", !state.visible);
    }

    applyLayerVisibility(layerKey);
  };

  for (const item of document.querySelectorAll(".legend-item")) {
    item.addEventListener("click", () => toggleLegendItem(item));
  }
  for (const chip of document.querySelectorAll(".layer-toggle")) {
    chip.addEventListener("click", () => toggleLayer(chip));
  }
}
