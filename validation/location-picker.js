(function () {
    'use strict';
    const initialized = new WeakSet();
    const dialogHooks = new WeakSet();

    function setup(root) {
        if (initialized.has(root)) return;
        initialized.add(root);
        const mapElement = root.querySelector('[data-location-map]');
        const latInput = root.querySelector('[data-location-latitude]');
        const lngInput = root.querySelector('[data-location-longitude]');
        const status = root.querySelector('[data-location-status]');
        const provinceSelect = root.querySelector('[data-location-province]');
        const citySelect = root.querySelector('[data-location-city]');
        const barangaySelect = root.querySelector('[data-location-barangay]');
        const endpoint = root.dataset.locationApi;
        let locationSequence = 0;
        let marker = null;

        function fillLocationSelect(select, names, placeholder, getName) {
            if (!select) return;
            select.replaceChildren(new Option(placeholder, ''));
            names.forEach(item => {
                const name = getName(item);
                if (name) select.add(new Option(name, name));
            });
            select.disabled = names.length === 0;
        }

        async function loadLocationList(params = {}) {
            const url = new URL(endpoint, window.location.href);
            Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            const payload = await response.json();
            if (!response.ok || !payload.success) throw new Error(payload.error || 'Could not load Philippine locations.');
            return payload.data;
        }

        async function loadBarangays(province, city, selectedBarangay, sequence) {
            fillLocationSelect(barangaySelect, [], city ? 'Loading barangays...' : 'Select city / municipality first', item => item.name);
            if (!province || !city) return;
            try {
                const data = await loadLocationList({ province, city });
                if (sequence !== locationSequence || province !== provinceSelect.value || city !== citySelect.value) return;
                const barangays = data.barangays || [];
                fillLocationSelect(barangaySelect, barangays, 'Select barangay (optional)', item => item.name);
                if (selectedBarangay && barangays.some(item => item.name === selectedBarangay)) barangaySelect.value = selectedBarangay;
            } catch (error) {
                if (sequence !== locationSequence) return;
                fillLocationSelect(barangaySelect, [], 'Barangays unavailable', item => item.name);
                if (status) {
                    status.textContent = error.message || 'Could not load barangays.';
                    status.dataset.state = 'error';
                }
            }
        }

        async function loadCities(province, selectedCity, selectedBarangay, sequence) {
            fillLocationSelect(citySelect, [], province ? 'Loading cities / municipalities...' : 'Select province first', item => item);
            fillLocationSelect(barangaySelect, [], 'Select city / municipality first', item => item.name);
            if (!province) return;
            try {
                const data = await loadLocationList({ province });
                if (sequence !== locationSequence || province !== provinceSelect.value) return;
                const cities = data.cities || [];
                fillLocationSelect(citySelect, cities, 'Select city / municipality', item => item);
                if (selectedCity && cities.includes(selectedCity)) {
                    citySelect.value = selectedCity;
                    await loadBarangays(province, selectedCity, selectedBarangay, sequence);
                }
            } catch (error) {
                if (sequence !== locationSequence) return;
                fillLocationSelect(citySelect, [], 'Cities unavailable', item => item);
                if (status) {
                    status.textContent = error.message || 'Could not load cities / municipalities.';
                    status.dataset.state = 'error';
                }
            }
        }

        function clearMapPointForLocationChange() {
            if (latInput) latInput.value = '';
            if (lngInput) lngInput.value = '';
            if (marker) {
                marker.remove();
                marker = null;
            }
            if (status) {
                status.textContent = 'Location changed. Select a public point on the map or choose the correct barangay area.';
                status.dataset.state = '';
            }
        }

        async function initializeLocationSelects() {
            if (!provinceSelect || !citySelect || !barangaySelect || !endpoint) return;
            try {
                const data = await loadLocationList();
                const provinces = data.provinces || [];
                fillLocationSelect(provinceSelect, provinces, 'Select province', item => item);
                const currentProvince = root.dataset.currentProvince || '';
                if (currentProvince && provinces.includes(currentProvince)) {
                    provinceSelect.value = currentProvince;
                    const sequence = ++locationSequence;
                    await loadCities(currentProvince, root.dataset.currentCity || '', root.dataset.currentBarangay || '', sequence);
                }
            } catch (error) {
                fillLocationSelect(provinceSelect, [], 'Provinces unavailable', item => item);
                if (status) {
                    status.textContent = error.message || 'Could not load provinces.';
                    status.dataset.state = 'error';
                }
            }

            provinceSelect.addEventListener('change', () => {
                const sequence = ++locationSequence;
                clearMapPointForLocationChange();
                loadCities(provinceSelect.value, '', '', sequence);
            });
            citySelect.addEventListener('change', () => {
                const sequence = ++locationSequence;
                clearMapPointForLocationChange();
                loadBarangays(provinceSelect.value, citySelect.value, '', sequence);
            });
            barangaySelect.addEventListener('change', clearMapPointForLocationChange);
        }
        initializeLocationSelects();

        if (!mapElement || !latInput || !lngInput || !window.L) {
            const form = root.closest('form');
            if (form && !form.dataset.locationValidationBound) form.dataset.locationValidationBound = '1';
            return;
        }

        const bounds = L.latLngBounds([4.0, 114.0], [21.7, 127.5]);
        const map = L.map(mapElement, {
            center: [12.8797, 121.7740], zoom: 5, minZoom: 5, maxZoom: 18,
            maxBounds: bounds, maxBoundsViscosity: 1.0, scrollWheelZoom: false
        });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
        }).addTo(map);

        function setPoint(point, zoom) {
            if (!bounds.contains(point)) {
                status.textContent = 'Choose a point within the Philippines.';
                status.dataset.state = 'error';
                return;
            }
            if (!marker) {
                marker = L.marker(point, { draggable: true }).addTo(map);
                marker.on('dragend', () => setPoint(marker.getLatLng(), map.getZoom()));
            } else {
                marker.setLatLng(point);
            }
            latInput.value = Number(point.lat).toFixed(7);
            lngInput.value = Number(point.lng).toFixed(7);
            status.textContent = 'Location selected. Drag the marker or click the map to adjust.';
            status.dataset.state = 'selected';
            if (zoom) map.setView(point, zoom);
        }

        const initialLat = Number(latInput.value);
        const initialLng = Number(lngInput.value);
        if (latInput.value !== '' && lngInput.value !== '' && Number.isFinite(initialLat) && Number.isFinite(initialLng) && bounds.contains([initialLat, initialLng])) {
            setPoint(L.latLng(initialLat, initialLng), 14);
        }
        map.on('click', event => setPoint(event.latlng, Math.max(map.getZoom(), 12)));
        mapElement.addEventListener('keydown', event => {
            if ((event.key === 'Enter' || event.key === ' ') && marker) {
                event.preventDefault();
                map.panTo(marker.getLatLng());
            }
        });

        const dialog = root.closest('dialog');
        if (dialog) {
            const refreshMap = () => requestAnimationFrame(() => map.invalidateSize());
            dialog.addEventListener('toggle', refreshMap);
            dialog.addEventListener('close', refreshMap);
            if (window.ResizeObserver) {
                const observer = new ResizeObserver(refreshMap);
                observer.observe(mapElement);
            }
        }
        const form = root.closest('form');
        if (form && !form.dataset.locationValidationBound) {
            form.dataset.locationValidationBound = '1';
            form.addEventListener('submit', event => {
                const pickers = [...form.querySelectorAll('[data-location-picker]')];
                const incomplete = pickers.find(picker => {
                    const lat = picker.querySelector('[data-location-latitude]').value;
                    const lng = picker.querySelector('[data-location-longitude]').value;
                    return lat === '' || lng === '' || !Number.isFinite(Number(lat)) || !Number.isFinite(Number(lng));
                });
                if (incomplete) {
                    event.preventDefault();
                    const message = incomplete.querySelector('[data-location-status]');
                    message.textContent = 'Select a location on the map before saving this post.';
                    message.dataset.state = 'error';
                    incomplete.querySelector('[data-location-map]').focus();
                }
            });
        }
    }

    function initialize() {
        document.querySelectorAll('[data-location-picker]').forEach(root => {
            const dialog = root.closest('dialog');
            if (!dialog || dialog.open) {
                setup(root);
                return;
            }
            if (dialogHooks.has(dialog)) return;
            dialogHooks.add(dialog);
            dialog.addEventListener('toggle', () => {
                if (dialog.open) dialog.querySelectorAll('[data-location-picker]').forEach(setup);
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
    else initialize();
})();
