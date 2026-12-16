<!-- Visitor GPS Location Audit Trail Modal -->
<div id="visitorLocationAuditModal" class="bill-modal" style="display: none; position: fixed; inset: 0; align-items: center; justify-content: center; z-index: 2200; background: rgba(15,23,42,0.72); backdrop-filter: blur(6px); padding: 18px;">
    <div class="bill-modal-content" style="max-width: 1120px; width: 96%; max-height: 92vh; overflow: hidden; padding: 20px 24px; border-radius: 20px; background: #ffffff; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.35); display: flex; flex-direction: column; gap: 14px;">
        <!-- Header -->
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; padding-bottom: 12px; border-bottom: 1px solid #e2e8f0; flex-wrap: wrap;">
            <div>
                <h3 id="auditModalTitle" style="margin: 0; font-size: 18px; font-weight: 800; color: #0f172a;">GPS Location Audit Trail</h3>
                <div id="auditModalSubtitle" style="font-size: 12px; color: #64748b; margin-top: 3px; font-weight: 600;">Loading visitor details...</div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px;">
                <span id="auditLogCountBadge" style="font-size: 11px; font-weight: 800; background: #eff6ff; color: #1d4ed8; padding: 5px 10px; border-radius: 20px;">0 points</span>
                <button type="button" id="auditExportCsvBtn" onclick="exportVisitorAuditCsv()" class="btn btn-outline" style="background: #fff; border: 1px solid #cbd5e1; padding: 7px 12px; font-size: 12px; font-weight: 700; border-radius: 8px; cursor: pointer; color: #334155; display: none;">
                    Export CSV
                </button>
                <button type="button" onclick="closeVisitorLocationAuditModal()" class="btn btn-outline" style="background: #f1f5f9; border: 1px solid #cbd5e1; padding: 7px 14px; font-size: 12px; font-weight: 700; border-radius: 8px; cursor: pointer; color: #334155;">
                    Close
                </button>
            </div>
        </div>

        <!-- Body -->
        <div style="display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); gap: 16px; min-height: 0; flex: 1; overflow: hidden;" class="audit-modal-grid">
            <!-- Map Pane -->
            <div style="display: flex; flex-direction: column; min-height: 360px; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; background: #f8fafc;">
                <div id="visitorAuditMap" style="width: 100%; height: 100%; min-height: 400px;"></div>
            </div>

            <!-- Timestamped Coordinates Table -->
            <div style="display: flex; flex-direction: column; min-height: 0; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; background: #fff;">
                <div style="padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: 0.04em;">
                    Timestamped Coordinate History (Click a row to focus on map)
                </div>
                <div style="overflow-y: auto; flex: 1; max-height: 460px;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                        <thead style="position: sticky; top: 0; background: #f8fafc; z-index: 2;">
                            <tr style="border-bottom: 1px solid #e2e8f0; text-align: left; color: #64748b; font-size: 11px;">
                                <th style="padding: 8px 10px;">#</th>
                                <th style="padding: 8px 10px;">Timestamp</th>
                                <th style="padding: 8px 10px;">Event</th>
                                <th style="padding: 8px 10px;">Coordinates</th>
                            </tr>
                        </thead>
                        <tbody id="visitorAuditTableBody">
                            <tr>
                                <td colspan="4" style="padding: 28px; text-align: center; color: #94a3b8; font-weight: 600;">Loading...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    @media (max-width: 900px) {
        .audit-modal-grid {
            grid-template-columns: 1fr !important;
            overflow-y: auto !important;
        }
    }
    .audit-log-row:hover {
        background: #f1f5f9;
        cursor: pointer;
    }
</style>

<script>
(function () {
    let auditMap = null;
    let auditMapInitPromise = null;
    let auditLayerGroup = null;
    let auditMarkers = [];
    let currentAuditData = null;

    const SUBDIVISION_CENTER = [13.5453, 123.2568];
    const GIS_DIJKSTRA_URL = @json(asset('js/dijkstra.js') . '?v=' . filemtime(public_path('js/dijkstra.js')));
    const GIS_MAP_URL = @json(asset('js/gis-map.js') . '?v=' . filemtime(public_path('js/gis-map.js')));

    const EVENT_META = {
        entry:         { label: 'First Ping',    color: '#16a34a', bg: '#dcfce7' },
        movement:      { label: 'Moved',         color: '#2563eb', bg: '#dbeafe' },
        heartbeat:     { label: 'Stationary',    color: '#475569', bg: '#f1f5f9' },
        arrived_house: { label: 'Arrived House', color: '#0d9488', bg: '#ccfbf1' },
        left_house:    { label: 'Left House',    color: '#d97706', bg: '#fef3c7' },
        exit:          { label: 'Exited Gate',   color: '#dc2626', bg: '#fee2e2' },
    };

    function loadScriptOnce(id, src, isReadyFn) {
        return new Promise((resolve, reject) => {
            if (typeof isReadyFn === 'function' && isReadyFn()) {
                resolve();
                return;
            }
            const existing = document.getElementById(id);
            if (existing) {
                if (existing.dataset.loaded === 'true') {
                    resolve();
                    return;
                }
                existing.addEventListener('load', () => resolve(), { once: true });
                existing.addEventListener('error', reject, { once: true });
                return;
            }
            const script = document.createElement('script');
            script.id = id;
            script.src = src;
            script.onload = () => {
                script.dataset.loaded = 'true';
                resolve();
            };
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    async function ensureAuditMapDependenciesLoaded() {
        if (!document.getElementById('leaflet-audit-css') && !document.querySelector('link[href*="leaflet.css"]')) {
            const link = document.createElement('link');
            link.id = 'leaflet-audit-css';
            link.rel = 'stylesheet';
            link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(link);
        }

        await loadScriptOnce('leaflet-audit-js', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', () => !!window.L);

        // Load leaflet-rotate, dijkstra, and Althesa Subdivision GIS map script
        await loadScriptOnce(
            'leaflet-rotate-audit-js',
            'https://unpkg.com/leaflet-rotate@0.2.8/dist/leaflet-rotate.js',
            () => !!(window.L && window.L.Map && window.L.Map.prototype && typeof window.L.Map.prototype.setBearing === 'function')
        ).catch(() => {});

        await loadScriptOnce(
            'dijkstra-audit-js',
            GIS_DIJKSTRA_URL,
            () => typeof window.SubdivisionGraph !== 'undefined' || typeof window.findShortestPath === 'function'
        ).catch(() => {});

        await loadScriptOnce(
            'gis-map-audit-js',
            GIS_MAP_URL,
            () => typeof window.initGISMap === 'function'
        ).catch(() => {});
    }

    async function initAuditMap() {
        if (auditMap) {
            setTimeout(() => auditMap && auditMap.invalidateSize(), 150);
            return auditMap;
        }
        if (auditMapInitPromise) {
            return auditMapInitPromise;
        }

        auditMapInitPromise = (async () => {
            if (typeof window.initGISMap === 'function') {
                auditMap = await window.initGISMap('visitorAuditMap', {
                    interactive: true,
                    showRouting: false,
                    showCalibration: false,
                    liveNavigation: false,
                    bearing: -125.35
                });
            } else {
                auditMap = L.map('visitorAuditMap', { zoomControl: true }).setView(SUBDIVISION_CENTER, 17);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 20,
                    attribution: '&copy; OpenStreetMap'
                }).addTo(auditMap);
            }

            auditLayerGroup = L.layerGroup().addTo(auditMap);
            setTimeout(() => auditMap && auditMap.invalidateSize(), 180);
            return auditMap;
        })();

        try {
            return await auditMapInitPromise;
        } catch (err) {
            auditMapInitPromise = null;
            throw err;
        }
    }

    window.openVisitorLocationAuditModal = async function (visitorId) {
        const modal = document.getElementById('visitorLocationAuditModal');
        const titleEl = document.getElementById('auditModalTitle');
        const subtitleEl = document.getElementById('auditModalSubtitle');
        const badgeEl = document.getElementById('auditLogCountBadge');
        const tbody = document.getElementById('visitorAuditTableBody');
        const csvBtn = document.getElementById('auditExportCsvBtn');

        modal.style.display = 'flex';
        titleEl.textContent = 'GPS Location Audit Trail';
        subtitleEl.textContent = 'Loading coordinate history...';
        badgeEl.textContent = '...';
        csvBtn.style.display = 'none';
        tbody.innerHTML = '<tr><td colspan="4" style="padding: 28px; text-align: center; color: #94a3b8; font-weight: 600;">Loading location logs...</td></tr>';

        try {
            await ensureAuditMapDependenciesLoaded();
            await initAuditMap();
            auditLayerGroup.clearLayers();
            auditMarkers = [];

            const res = await fetch(`/api/visitors/${encodeURIComponent(visitorId)}/location-logs`, {
                headers: { 'Accept': 'application/json' }
            });
            if (!res.ok) {
                throw new Error('Failed to load location logs.');
            }
            const data = await res.json();
            currentAuditData = data;

            const v = data.visitor || {};
            const logs = data.logs || [];

            titleEl.textContent = `GPS Audit Trail — ${v.visitor_name || 'Visitor'}`;
            const timeParts = [
                v.arrival_time ? `In: ${v.arrival_time}` : null,
                v.house_arrived_at ? `House: ${v.house_arrived_at}` : null,
                v.left_house_at ? `Left House: ${v.left_house_at}` : null,
                v.exit_time ? `Out: ${v.exit_time}` : null,
            ].filter(Boolean).join(' • ');
            subtitleEl.textContent = `${v.destination || 'Subdivision'} | Status: ${v.status || 'N/A'}${timeParts ? ' | ' + timeParts : ''}`;
            badgeEl.textContent = `${logs.length} ${logs.length === 1 ? 'point' : 'points'}`;

            if (!logs.length) {
                tbody.innerHTML = '<tr><td colspan="4" style="padding: 36px 16px; text-align: center; color: #94a3b8; font-weight: 600;">No GPS coordinates recorded for this visitor yet.</td></tr>';
                auditMap.setView(SUBDIVISION_CENTER, 17);
                setTimeout(() => auditMap && auditMap.invalidateSize(), 150);
                return;
            }

            csvBtn.style.display = 'inline-flex';
            const latLngs = [];
            tbody.innerHTML = '';

            logs.forEach((log, idx) => {
                const meta = EVENT_META[log.event_type] || { label: log.event_type, color: '#2563eb', bg: '#dbeafe' };
                const coord = [log.lat, log.lng];
                latLngs.push(coord);

                const marker = L.circleMarker(coord, {
                    radius: (idx === 0 || idx === logs.length - 1 || log.event_type === 'arrived_house' || log.event_type === 'left_house') ? 8 : 6,
                    color: '#ffffff',
                    weight: 2.5,
                    fillColor: meta.color,
                    fillOpacity: 1
                }).bindPopup(
                    `<div style="font-size:12px; line-height:1.4;">
                        <strong>#${idx + 1} ${meta.label}</strong><br>
                        <span>${log.date_formatted} ${log.time_formatted}</span><br>
                        <code style="font-size:11px;">${log.lat.toFixed(6)}, ${log.lng.toFixed(6)}</code>
                    </div>`
                ).addTo(auditLayerGroup);
                auditMarkers.push(marker);

                const tr = document.createElement('tr');
                tr.className = 'audit-log-row';
                tr.style.borderBottom = '1px solid #f1f5f9';
                tr.innerHTML = `
                    <td style="padding: 8px 10px; font-weight: 700; color: #64748b;">${idx + 1}</td>
                    <td style="padding: 8px 10px;">
                        <div style="font-weight: 700; color: #0f172a;">${log.time_formatted}</div>
                        <div style="font-size: 10px; color: #94a3b8;">${log.date_formatted}</div>
                    </td>
                    <td style="padding: 8px 10px;">
                        <span style="display:inline-block; padding: 2px 8px; border-radius: 12px; font-size: 10px; font-weight: 800; background:${meta.bg}; color:${meta.color};">${meta.label}</span>
                    </td>
                    <td style="padding: 8px 10px; font-family: monospace; font-size: 11px; color: #334155;">
                        ${log.lat.toFixed(6)}, ${log.lng.toFixed(6)}
                    </td>
                `;
                tr.addEventListener('click', () => {
                    auditMap.setView(coord, 19);
                    marker.openPopup();
                });
                tbody.appendChild(tr);
            });

            if (latLngs.length > 1) {
                L.polyline(latLngs, { color: '#2563eb', weight: 4, opacity: 0.9, dashArray: '8, 6' }).addTo(auditLayerGroup);
                auditMap.fitBounds(L.latLngBounds(latLngs), { padding: [36, 36], maxZoom: 19 });
            } else {
                auditMap.setView(latLngs[0], 18);
            }
            setTimeout(() => auditMap && auditMap.invalidateSize(), 150);
        } catch (err) {
            console.error(err);
            tbody.innerHTML = '<tr><td colspan="4" style="padding: 28px; text-align: center; color: #dc2626; font-weight: 600;">Could not load location audit logs.</td></tr>';
        }
    };

    window.closeVisitorLocationAuditModal = function () {
        const modal = document.getElementById('visitorLocationAuditModal');
        if (modal) modal.style.display = 'none';
    };

    window.exportVisitorAuditCsv = function () {
        if (!currentAuditData || !currentAuditData.logs || !currentAuditData.logs.length) return;
        const v = currentAuditData.visitor || {};
        const rows = [
            ['#', 'Visitor', 'Date', 'Time', 'ISO Timestamp', 'Event', 'At Destination', 'Latitude', 'Longitude']
        ];
        currentAuditData.logs.forEach((log, idx) => {
            rows.push([
                idx + 1,
                `"${(v.visitor_name || '').replace(/"/g, '""')}"`,
                `"${log.date_formatted}"`,
                `"${log.time_formatted}"`,
                `"${log.recorded_at || ''}"`,
                `"${log.event_type}"`,
                log.is_at_destination ? 'Yes' : 'No',
                log.lat.toFixed(8),
                log.lng.toFixed(8),
            ]);
        });
        const csvContent = rows.map(r => r.join(',')).join('\n');
        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `visitor-${v.id || 'audit'}-gps-logs.csv`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    };
})();
</script>
