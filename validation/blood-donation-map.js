(function () {
    'use strict';
    const matching = window.BLifeBloodMatching;
    if (!window.L || !matching) return;
    const distanceKm = matching.distanceKm;

    const philippinesBounds = L.latLngBounds([4.0, 114.0], [21.7, 127.5]);
    const philippinesDisplayBounds = L.latLngBounds([4.2, 116.5], [21.4, 127.1]);
    const defaultMapCenter = [12.5, 121.0];

    function textNode(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        node.textContent = text == null ? '' : String(text);
        return node;
    }

    function postHref(item, config) {
        const prefix = item.type === 'request' ? config.requestHref : config.offerHref;
        const [path, fragment = ''] = String(prefix).split('#', 2);
        const url = new URL(path, window.location.href);
        // Resolve older posts beyond the ordinary feed limit and focus their cards.
        url.searchParams.set(item.type === 'request' ? 'map_request' : 'map_post', String(item.id));
        url.hash = `${fragment.replace(/-$/, '')}-${encodeURIComponent(item.id)}`;
        return url.href;
    }

    function createPopup(item, config) {
        const popup = document.createElement('div');
        popup.className = 'blood-map-popup';
        const isRequest = item.type === 'request';
        const heading = isRequest ? `Blood request - ${item.blood_type || 'Blood type not specified'}` : `Donation offer - ${item.blood_type || 'Blood type not specified'}`;
        popup.append(textNode('h3', '', heading));
        const locationLabel = item.location || 'Location not specified';
        const approximate = item.location_level === 'province' || item.coordinate_source === 'municipality_centroid' || item.approximate;
        popup.append(textNode('p', approximate ? 'map-popup-location map-popup-approximate' : 'map-popup-location', locationLabel + (approximate ? ' · Approximate' : '')));
        if (isRequest) {
            popup.append(textNode('p', 'map-popup-detail', `${item.units} ${Number(item.units) === 1 ? 'unit' : 'units'} needed · ${String(item.urgency || 'routine').replace(/^./, c => c.toUpperCase())}`));
            if (item.facility) popup.append(textNode('p', 'map-popup-detail', `Facility · ${item.facility}`));
            if (item.needed_by) popup.append(textNode('p', 'map-popup-detail', `Needed by · ${item.needed_by}`));
        } else {
            popup.append(textNode('p', 'map-popup-availability', item.available_date ? `Available · ${item.available_date}` : 'Available'));
        }
        if (item.publisher_name) popup.append(textNode('p', item.facility_verified ? 'map-popup-verified' : 'map-popup-publisher', item.publisher_name + (item.facility_verified ? ' - Verified facility' : '')));
        const link = document.createElement('a');
        link.className = 'blood-map-popup-link';
        link.href = postHref(item, config);
        link.textContent = isRequest ? 'View Request' : 'View Offer';
        popup.append(link);
        return popup;
    }

    function markerIcon(type) {
        const isRequest = type === 'request';
        return L.divIcon({
            className: '',
            html: `<span class="blood-map-marker blood-map-marker-${isRequest ? 'request' : 'offer'}"><i class="fa-solid ${isRequest ? 'fa-droplet' : 'fa-hand-holding-heart'}" aria-hidden="true"></i></span>`,
            iconSize: [38, 42], iconAnchor: [19, 39], popupAnchor: [0, -36]
        });
    }

    function normalized(value) { return String(value || '').trim().toLocaleLowerCase(); }

    async function loadMap(element) {
        const nearbyRadiusKm = [25, 50, 100, 200].includes(Number(element.dataset.nearbyRadius)) ? Number(element.dataset.nearbyRadius) : 50;
        const defaultMapZoom = [5, 5.5, 6].includes(Number(element.dataset.defaultZoom)) ? Number(element.dataset.defaultZoom) : 5.5;
        const showRequests = element.dataset.showRequests !== '0';
        const showOffers = element.dataset.showOffers !== '0';
        const page = element.closest('.blood-map-page');
        const status = page.querySelector('[data-blood-map-status]');
        const filterForm = page.querySelector('[data-blood-map-filters]');
        const filters = Object.fromEntries(Array.from(filterForm.querySelectorAll('[data-filter]'), input => [input.dataset.filter, input]));
        const locationInput = page.querySelector('[data-location-search]');
        const locationStatus = page.querySelector('[data-location-status]');
        const locationProvince = page.querySelector('[data-location-province]');
        const locationCity = page.querySelector('[data-location-city]');
        const locationBarangay = page.querySelector('[data-location-barangay]');
        const locationsToggle = page.querySelector('[data-locations-toggle]');
        const locationsPanel = page.querySelector('[data-locations-panel]');
        const locationsClose = page.querySelector('[data-locations-close]');
        const refreshButton = page.querySelector('[data-map-refresh]');
        const nearbyButton = page.querySelector('[data-nearby-toggle]');
        const nearbyCount = page.querySelector('[data-nearby-count]');
        const fullMapButton = page.querySelector('[data-map-fullscreen]');
        const exitFullMapButton = page.querySelector('[data-map-exit]');
        const resetViewButton = page.querySelector('[data-map-reset-view]');
        const nearbySlot = page.querySelector('[data-map-nearby-slot]');
        const filterDisclosure = page.querySelector('[data-map-filter-disclosure]');
        const matchStatus = page.querySelector('[data-match-status]');
        const matchBloodType = page.querySelector('[data-match-blood-type]');
        const matchDonors = page.querySelector('[data-match-donors]');
        const matchRequests = page.querySelector('[data-match-requests]');
        const viewAllOffers = page.querySelector('[data-view-all-offers]');
        const viewAllRequests = page.querySelector('[data-view-all-requests]');
        const markersByKey = new Map();
        let matchesReady = false;
        let asOfDate = '';
        let viewerBloodType = null;
        const nearbyPlaceholder = document.createComment('nearby control position');
        nearbyButton.before(nearbyPlaceholder);
        let bodyScrollY = 0;
        let previousBodyOverflow = '';
        let isDefaultOverview = true;
        let applyingOverviewFit = false;
        const map = L.map(element, { center: defaultMapCenter, zoom: defaultMapZoom, zoomSnap: 0.5, minZoom: 4, maxZoom: 18, maxBounds: philippinesBounds, maxBoundsViscosity: 1.0 });
        if (map.zoomControl) map.zoomControl.setPosition('bottomright');
        map.on('movestart zoomstart', () => {
            if (!applyingOverviewFit) isDefaultOverview = false;
        });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        const endpoint = new URL(element.dataset.endpoint, window.location.href);
        let items = [];
        let viewerLocation = null;
        let unmappedCount = 0;
        let nearbyOnly = false;
        let visibleItems = [];
        let refreshing = false;
        const locations = new Map();
        let locationRecords = [];
        const markerLayer = typeof L.markerClusterGroup === 'function'
            ? L.markerClusterGroup({ showCoverageOnHover: false, spiderfyOnMaxZoom: true, maxClusterRadius: 55 })
            : L.featureGroup();
        markerLayer.addTo(map);
        map.on('popupopen', () => {
            filterDisclosure.open = false;
            setLocationsPanel(false);
        });

        function resizeMapAfterLayout() {
            window.requestAnimationFrame(() => {
                map.invalidateSize({ pan: false });
                window.setTimeout(() => {
                    map.invalidateSize({ pan: false });
                    if (isDefaultOverview) setDefaultView();
                }, 120);
            });
        }

        function setFullMapMode(active) {
            if (active === page.classList.contains('is-fullscreen')) return;
            if (active) {
                bodyScrollY = window.scrollY;
                previousBodyOverflow = document.body.style.overflow;
                page.classList.add('is-fullscreen');
                document.body.classList.add('blood-map-fullscreen-open');
                nearbySlot.append(nearbyButton);
                fullMapButton.hidden = true;
                exitFullMapButton.hidden = false;
                exitFullMapButton.focus();
            } else {
                nearbyPlaceholder.parentNode.insertBefore(nearbyButton, nearbyPlaceholder.nextSibling);
                page.classList.remove('is-fullscreen');
                document.body.classList.remove('blood-map-fullscreen-open');
                document.body.style.overflow = previousBodyOverflow;
                filterDisclosure.open = false;
                setLocationsPanel(false);
                fullMapButton.hidden = false;
                exitFullMapButton.hidden = true;
                window.scrollTo(0, bodyScrollY);
                fullMapButton.focus();
            }
            resizeMapAfterLayout();
        }

        function setLocationsPanel(open) {
            if (open) {
                filterDisclosure.open = false;
                locationsPanel.hidden = false;
                window.requestAnimationFrame(() => locationsPanel.classList.add('is-open'));
                locationsToggle.setAttribute('aria-expanded', 'true');
                return;
            }
            locationsPanel.classList.remove('is-open');
            locationsToggle.setAttribute('aria-expanded', 'false');
            window.setTimeout(() => {
                if (!locationsPanel.classList.contains('is-open')) locationsPanel.hidden = true;
            }, 180);
        }

        function setDefaultView() {
            const viewportFitZoom = map.getBoundsZoom(philippinesDisplayBounds, false, L.point(24, 24));
            const zoom = Math.max(map.getMinZoom(), Math.min(defaultMapZoom, viewportFitZoom));
            applyingOverviewFit = true;
            map.setView(defaultMapCenter, zoom, { animate: false });
            isDefaultOverview = true;
            window.setTimeout(() => { applyingOverviewFit = false; }, 0);
        }

        function syncNearbyButton() {
            nearbyButton.setAttribute('aria-pressed', nearbyOnly ? 'true' : 'false');
            nearbyButton.textContent = nearbyOnly ? 'Show All Posts' : 'Show Nearby';
        }

        function focusNearbyResults() {
            if (!viewerLocation) return;
            map.invalidateSize({ pan: false });
            isDefaultOverview = false;
            const points = visibleItems.map(item => [Number(item.latitude), Number(item.longitude)]);
            if (points.length > 1) {
                map.fitBounds(points, { padding: [32, 32], maxZoom: 11 });
            } else if (points.length === 1) {
                map.setView(points[0], 11);
            } else {
                const zoom = viewerLocation.location_level === 'province' ? 8 : 10;
                map.setView([Number(viewerLocation.latitude), Number(viewerLocation.longitude)], zoom);
            }
        }

        function setNearbyMode(active, focusResults = true) {
            nearbyOnly = Boolean(active && viewerLocation);
            syncNearbyButton();
            renderMarkers();
            if (nearbyOnly && focusResults) focusNearbyResults();
            else if (!nearbyOnly) setDefaultView();
        }

        function resetMapView() {
            nearbyOnly = false;
            syncNearbyButton();
            renderMarkers();
            setDefaultView();
        }

        fullMapButton.addEventListener('click', () => setFullMapMode(true));
        exitFullMapButton.addEventListener('click', () => setFullMapMode(false));
        resetViewButton.addEventListener('click', resetMapView);
        document.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            if (!locationsPanel.hidden) {
                setLocationsPanel(false);
                return;
            }
            if (page.classList.contains('is-fullscreen')) setFullMapMode(false);
        });
        locationsToggle.addEventListener('click', () => setLocationsPanel(locationsPanel.hidden));
        locationsClose.addEventListener('click', () => {
            setLocationsPanel(false);
            locationsToggle.focus();
        });
        filterDisclosure.addEventListener('toggle', () => {
            if (filterDisclosure.open) setLocationsPanel(false);
        });
        locationProvince.addEventListener('change', () => {
            populateLocationCities();
            const rows = locationRecords.filter(location => normalized(location.province) === normalized(locationProvince.value));
            if (locationProvince.value && focusLocationRecords(rows, 8)) {
                isDefaultOverview = false;
                locationStatus.textContent = `Showing ${locationProvince.value}.`;
                setLocationsPanel(false);
                locationsToggle.focus();
            }
        });
        locationCity.addEventListener('change', () => {
            populateLocationBarangays();
            const rows = locationRecords.filter(location => normalized(location.province) === normalized(locationProvince.value) && normalized(location.city) === normalized(locationCity.value));
            if (locationCity.value && focusLocationRecords(rows, 11)) {
                isDefaultOverview = false;
                locationStatus.textContent = `Showing ${locationCity.value}, ${locationProvince.value}.`;
                setLocationsPanel(false);
                locationsToggle.focus();
            }
        });
        locationBarangay.addEventListener('change', () => {
            const location = locationRecords.find(row => normalized(row.province) === normalized(locationProvince.value) && normalized(row.city) === normalized(locationCity.value) && normalized(row.barangay) === normalized(locationBarangay.value));
            if (location && focusLocationRecords([location], 13)) {
                isDefaultOverview = false;
                locationStatus.textContent = `Showing ${locationBarangay.value}, ${locationCity.value}.`;
                setLocationsPanel(false);
                locationsToggle.focus();
            }
        });

        async function fetchMapItems() {
            const fetchedItems = [];
            let offset = 0;
            let pagePayload;
            while (offset <= 100000) {
                endpoint.searchParams.set('limit', '500');
                endpoint.searchParams.set('offset', String(offset));
                const response = await fetch(endpoint.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                const payload = await response.json();
                if (!response.ok || !payload.success || !payload.data) throw new Error(payload?.error?.message || 'Map data could not be loaded.');
                if (!pagePayload) pagePayload = payload.data;
                const batch = [...(payload.data.requests || []), ...(payload.data.donations || [])];
                fetchedItems.push(...batch);
                if (!payload.data.has_more) break;
                offset += 500;
            }
            return { items: fetchedItems, viewerLocation: pagePayload?.viewer_location || null, viewerBloodType: pagePayload?.viewer_blood_type || null, unmappedCount: Number(pagePayload?.unmapped_count || 0), asOfDate: pagePayload?.as_of_date || '' };
        }

        function updateMatchingAvailability() {
            if (!matchesReady) return;
            matchStatus.textContent = viewerLocation?.location || 'Saved location unavailable';
            if (element.dataset.clinicPanel === '1') {
                const facilityTypes = [...new Set(items.filter(item => item.is_owner && (item.status === 'open' || item.status === 'available')).map(item => item.blood_type).filter(Boolean))];
                const label = facilityTypes.length === 1 ? facilityTypes[0] : facilityTypes.length > 1 ? 'Multiple' : '—';
                matchBloodType.textContent = label;
                matchBloodType.setAttribute('aria-label', `Facility blood type${facilityTypes.length === 1 ? '' : 's'} ${label}`);
            } else {
                matchBloodType.textContent = viewerBloodType || '—';
                matchBloodType.setAttribute('aria-label', `Your blood type ${viewerBloodType || 'not set'}`);
            }
        }

        function renderMatchColumn(list, matches, type, emptyText) {
            list.replaceChildren();
            if (!matches.length) {
                list.append(textNode('li', 'blood-map-match-empty', emptyText));
                return;
            }
            matches.slice(0, 2).forEach(({ item }) => {
                const row = document.createElement('li');
                const copy = textNode('div', 'blood-map-match-copy', '');
                const heading = textNode('div', 'blood-map-match-card-heading', '');
                heading.append(textNode('strong', '', type === 'request' ? `Blood Type ${item.blood_type}` : `${item.blood_type} Offer`));
                heading.append(textNode('span', `blood-map-match-status-badge ${type === 'request' ? `is-${item.urgency || 'routine'}` : 'is-available'}`,
                    type === 'request' ? String(item.urgency || 'routine').replace(/^./, c => c.toUpperCase()) : 'Available'));
                copy.append(heading);
                copy.append(textNode('p', '', `${item.location || 'Public area'} · Nearby`));
                const actions = textNode('div', 'blood-map-match-actions', '');
                const view = textNode('a', '', type === 'request' ? 'View Request' : 'View Offer');
                view.href = postHref(item, element.dataset);
                const locate = textNode('a', '', 'View Map');
                locate.href = '#blood-map';
                locate.addEventListener('click', event => { event.preventDefault(); locateMatch(item); });
                actions.append(view, locate);
                row.append(copy, actions);
                list.append(row);
            });
        }

        function renderMatching() {
            updateMatchingAvailability();
            const result = matching.findPanelMatches(items, {
                role: element.dataset.clinicPanel === '1' ? 'clinic' : 'user',
                bloodType: viewerBloodType,
                viewerLocation,
                radius: 50,
                showRequests,
                showOffers
            });
            const noRequestType = !showRequests ? 'Requests hidden on this map.'
                : element.dataset.clinicPanel !== '1' && (!viewerLocation || !viewerBloodType) ? 'Add profile blood type and location.'
                    : 'No matching blood requests found nearby.';
            const noDonorType = !showOffers ? 'Offers hidden on this map.'
                : !items.some(item => item.type === 'request' && item.is_owner && item.status === 'open') ? 'No active blood request to match with donors.'
                    : 'No matching donors found nearby.';
            renderMatchColumn(matchDonors, result.donors, 'donation', noDonorType);
            renderMatchColumn(matchRequests, result.requests, 'request', noRequestType);
            viewAllOffers.href = element.dataset.offerListHref;
            viewAllRequests.href = element.dataset.requestListHref;
            viewAllOffers.hidden = result.donors.length === 0;
            viewAllRequests.hidden = result.requests.length === 0;
        }

        function locateMatch(item) {
            const key = `${item.type}:${item.id}`;
            if (!markersByKey.has(key)) {
                filters.type.value = item.type;
                filters['blood-type'].value = 'all';
                filters.urgency.value = 'all';
                nearbyOnly = false;
                nearbyButton.setAttribute('aria-pressed', 'false');
                nearbyButton.textContent = 'Show Nearby';
                updateUrgencyVisibility();
                renderMarkers();
            }
            const marker = markersByKey.get(key);
            if (!marker) return;
            element.scrollIntoView({ behavior: 'smooth', block: 'center' });
            map.invalidateSize({ pan: false });
            isDefaultOverview = false;
            map.setView(marker.getLatLng(), 12);
            const openPopup = () => marker.openPopup();
            if (typeof markerLayer.zoomToShowLayer === 'function') markerLayer.zoomToShowLayer(marker, openPopup);
            else openPopup();
        }

        function populateLocations() {
            locations.clear();
            locationRecords = items.map(item => ({
                label: String(item.location || `${item.city || ''}, ${item.province || ''}`).trim(),
                province: String(item.province || '').trim(),
                city: String(item.city || '').trim(),
                barangay: String(item.barangay || '').trim(),
                latitude: Number(item.latitude),
                longitude: Number(item.longitude)
            })).filter(location => location.province && Number.isFinite(location.latitude) && Number.isFinite(location.longitude));
            items.forEach(item => {
                const key = normalized(item.location || `${item.city || ''}, ${item.province || ''}`);
                if (!key || locations.has(key)) return;
                locations.set(key, {
                    label: item.location || `${item.city || ''}, ${item.province || ''}`,
                    latitude: Number(item.latitude), longitude: Number(item.longitude),
                    province: String(item.province || '').trim(), city: String(item.city || '').trim()
                });
            });
            const previousProvince = locationProvince.value;
            fillLocationSelect(locationProvince, [...new Set(locationRecords.map(location => location.province))].sort((a, b) => a.localeCompare(b)), 'Select province');
            if ([...locationProvince.options].some(option => option.value === previousProvince)) locationProvince.value = previousProvince;
            populateLocationCities();
        }

        function fillLocationSelect(select, values, placeholder) {
            select.replaceChildren(new Option(placeholder, ''));
            values.forEach(value => select.append(new Option(value, value)));
            select.disabled = values.length === 0;
        }

        function focusLocationRecords(records, zoom) {
            const points = records.filter(location => philippinesBounds.contains([location.latitude, location.longitude]));
            if (!points.length) return false;
            if (points.length > 1) {
                map.fitBounds(points.map(location => [location.latitude, location.longitude]), { padding: [36, 36], maxZoom: zoom });
            } else {
                map.setView([points[0].latitude, points[0].longitude], zoom);
            }
            return true;
        }

        function populateLocationCities() {
            const province = locationProvince.value;
            const previousCity = locationCity.value;
            const rows = locationRecords.filter(location => normalized(location.province) === normalized(province));
            const cities = [...new Set(rows.map(location => location.city).filter(Boolean))].sort((a, b) => a.localeCompare(b));
            fillLocationSelect(locationCity, cities, 'Select city / municipality');
            if (!province) locationCity.disabled = true;
            if (cities.includes(previousCity)) locationCity.value = previousCity;
            populateLocationBarangays();
        }

        function populateLocationBarangays() {
            const province = locationProvince.value;
            const city = locationCity.value;
            const previousBarangay = locationBarangay.value;
            const rows = locationRecords.filter(location => normalized(location.province) === normalized(province) && normalized(location.city) === normalized(city));
            const barangays = [...new Set(rows.map(location => location.barangay).filter(Boolean))].sort((a, b) => a.localeCompare(b));
            fillLocationSelect(locationBarangay, barangays, barangays.length ? 'Select barangay' : 'No barangay map data available');
            locationBarangay.disabled = !city || barangays.length === 0;
            if (barangays.includes(previousBarangay)) locationBarangay.value = previousBarangay;
        }

        function currentMatches() {
            const selectedType = filters.type.value;
            const selectedBlood = filters['blood-type'].value;
            const selectedUrgency = filters.urgency.value;
            return items.filter(item => {
                if (item.type === 'request' && !showRequests) return false;
                if (item.type === 'donation' && !showOffers) return false;
                if (selectedType !== 'all' && item.type !== selectedType) return false;
                if (selectedBlood !== 'all' && normalized(item.blood_type) !== normalized(selectedBlood)) return false;
                if (selectedUrgency !== 'all' && (item.type !== 'request' || normalized(item.urgency) !== selectedUrgency)) return false;
                return true;
            });
        }

        function updateNearbyCount(matches) {
            if (!viewerLocation) {
                nearbyCount.textContent = 'Nearby counts unavailable';
                return;
            }
            const nearby = matches.filter(item => distanceKm(viewerLocation, item) <= nearbyRadiusKm);
            const requestCount = nearby.filter(item => item.type === 'request').length;
            const offerCount = nearby.filter(item => item.type === 'donation').length;
            nearbyCount.textContent = `${requestCount} ${requestCount === 1 ? 'Request' : 'Requests'} · ${offerCount} ${offerCount === 1 ? 'Offer' : 'Offers'} nearby`;
        }

        function renderMarkers() {
            markerLayer.clearLayers();
            markersByKey.clear();
            const matches = currentMatches();
            updateNearbyCount(matches);
            visibleItems = matches.filter(item => {
                const latitude = Number(item.latitude); const longitude = Number(item.longitude);
                if (!Number.isFinite(latitude) || !Number.isFinite(longitude) || !philippinesBounds.contains([latitude, longitude])) return false;
                return !nearbyOnly || (viewerLocation && distanceKm(viewerLocation, item) <= nearbyRadiusKm);
            });
            visibleItems.forEach(item => {
                const latitude = Number(item.latitude); const longitude = Number(item.longitude);
                const marker = L.marker([latitude, longitude], { icon: markerIcon(item.type), title: `${item.type === 'request' ? 'Blood request' : 'Donation offer'} - ${item.blood_type || ''}` })
                    .bindPopup(createPopup(item, {
                        requestHref: element.dataset.requestHref,
                        offerHref: element.dataset.offerHref,
                        clinicPanel: element.dataset.clinicPanel === '1'
                    }))
                    .addTo(markerLayer);
                markersByKey.set(`${item.type}:${item.id}`, marker);
            });
            const count = visibleItems.length;
            if (count === 0) {
                const icon = textNode('i', 'fa-solid fa-magnifying-glass blood-map-empty-icon', '');
                icon.setAttribute('aria-hidden', 'true');
                const copy = textNode('span', 'blood-map-empty-copy', '');
                copy.append(textNode('strong', '', 'No nearby posts found.'), textNode('span', '', 'Try adjusting your filters or viewing all posts.'));
                status.replaceChildren(icon, copy);
                status.dataset.state = 'empty';
            } else {
                status.textContent = `${count} ${count === 1 ? 'post' : 'posts'} shown`;
                status.dataset.state = 'ready';
            }
        }

        function updateUrgencyVisibility() {
            const isRequests = filters.type.value !== 'donation';
            page.querySelector('[data-urgency-filter]').hidden = !isRequests;
            if (!isRequests) filters.urgency.value = 'all';
        }

        async function refreshMapData() {
            if (refreshing) return;
            refreshing = true;
            matchesReady = false;
            refreshButton.disabled = true; refreshButton.textContent = 'Refreshing...';
            try {
                const result = await fetchMapItems();
                items = result.items; viewerLocation = result.viewerLocation; unmappedCount = result.unmappedCount;
                viewerBloodType = result.viewerBloodType;
                asOfDate = result.asOfDate;
                matchesReady = true;
                nearbyButton.disabled = !viewerLocation;
                locationStatus.textContent = '';
                populateLocations(); updateUrgencyVisibility(); renderMarkers();
                renderMatching();
            } catch (error) {
                matchesReady = false;
                matchDonors.replaceChildren(textNode('li', 'blood-map-match-empty', 'Matching posts are unavailable.'));
                matchRequests.replaceChildren(textNode('li', 'blood-map-match-empty', 'Matching posts are unavailable.'));
                viewAllOffers.hidden = true;
                viewAllRequests.hidden = true;
                matchStatus.textContent = 'Matching data unavailable';
                status.textContent = error.message || 'Map data could not be loaded. Please try again.';
                status.dataset.state = 'error';
            } finally {
                refreshing = false;
                refreshButton.disabled = false; refreshButton.textContent = 'Refresh posts';
            }
        }

        filterForm.addEventListener('submit', event => event.preventDefault());
        filterForm.addEventListener('change', event => {
            updateUrgencyVisibility(); renderMarkers();
            if (nearbyOnly) focusNearbyResults();
        });
        filterForm.addEventListener('reset', () => window.setTimeout(() => {
            nearbyOnly = false; syncNearbyButton();
            updateUrgencyVisibility(); renderMarkers(); setDefaultView();
        }, 0));

        function goToLocation() {
            const query = normalized(locationInput.value);
            if (!query) { locationStatus.textContent = 'Enter a city or province.'; return; }
            const cityMatches = locationRecords.filter(location => normalized(location.city) === query);
            const provinceMatches = locationRecords.filter(location => normalized(location.province) === query);
            const exactMatch = locations.get(query);
            let label = '';
            let focused = false;
            if (cityMatches.length) {
                focused = focusLocationRecords(cityMatches, 11);
                label = `${cityMatches[0].city}, ${cityMatches[0].province}`;
            } else if (provinceMatches.length) {
                focused = focusLocationRecords(provinceMatches, 8);
                label = provinceMatches[0].province;
            } else if (exactMatch && philippinesBounds.contains([exactMatch.latitude, exactMatch.longitude])) {
                map.setView([exactMatch.latitude, exactMatch.longitude], Math.max(map.getZoom(), 11));
                label = exactMatch.label;
                focused = true;
            }
            if (!focused) { locationStatus.textContent = 'No mapped city or province matches that search.'; return; }
            isDefaultOverview = false;
            nearbyOnly = false; syncNearbyButton(); renderMarkers();
            locationStatus.textContent = `Map centered on ${label}.`;
            setLocationsPanel(false);
            locationsToggle.focus();
        }
        refreshButton.addEventListener('click', async () => {
            await refreshMapData();
            if (nearbyOnly) focusNearbyResults();
            else setDefaultView();
        });
        nearbyButton.addEventListener('click', () => {
            if (!viewerLocation) return;
            setNearbyMode(!nearbyOnly);
        });
        page.querySelector('[data-location-go]').addEventListener('click', goToLocation);
        locationInput.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); goToLocation(); } });
        window.addEventListener('focus', refreshMapData);
        document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') refreshMapData(); });
        window.setInterval(refreshMapData, 60000);
        map.whenReady(setDefaultView);
        refreshMapData();
        if (window.ResizeObserver) new ResizeObserver(() => map.invalidateSize()).observe(element);
        else if (window.addEventListener) window.addEventListener('resize', () => map.invalidateSize());
    }

    function initialize() {
        if (!window.L) return;
        document.querySelectorAll('[data-blood-map]').forEach(element => loadMap(element));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
