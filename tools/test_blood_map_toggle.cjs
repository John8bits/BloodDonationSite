// Run with: node --test tools/test_blood_map_toggle.cjs
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const matching = require('../validation/blood-type-matching.js');

function createMapHarness() {
    const elements = {};
    class Node {
        constructor(dataset = {}) {
            this.dataset = dataset;
            this.listeners = {};
            this.children = [];
            this.attributes = {};
            this.value = '';
            this.hidden = false;
            this.textContent = '';
            this.classList = {
                values: new Set(),
                add: value => this.classList.values.add(value),
                remove: value => this.classList.values.delete(value),
                contains: value => this.classList.values.has(value)
            };
        }
        addEventListener(name, callback) { this.listeners[name] = callback; }
        emit(name, event = {}) { this.listeners[name]?.(event); }
        click() { this.emit('click', { preventDefault() {} }); }
        append(...nodes) { this.children.push(...nodes); }
        replaceChildren(...nodes) { this.children = nodes; }
        setAttribute(name, value) { this.attributes[name] = value; }
        before(node) { node.parentNode = { insertBefore() {} }; }
        focus() {}
        scrollIntoView() {}
        querySelectorAll() { return this.controls || []; }
    }
    const mapStatus = elements.mapStatus = new Node();
    const nearbyCount = elements.nearbyCount = new Node();
    const bloodMapStatus = elements.bloodMapStatus = new Node();
    elements.nearbyButton = new Node();
    const filters = ['type', 'blood-type', 'urgency'].map((name, i) => {
        const node = new Node({ filter: name });
        node.value = i === 0 ? 'all' : 'all';
        return node;
    });
    const form = elements.form = new Node();
    form.controls = filters;
    form.reset = () => form.emit('reset');
    const make = key => (elements[key] = new Node());
    const matchStatus = make('matchStatus');
    const matchBloodType = make('matchBloodType');
    const matchDonors = make('matchDonors');
    const matchRequests = make('matchRequests');
    const viewAllOffers = make('viewAllOffers');
    const viewAllRequests = make('viewAllRequests');
    const locationProvince = make('locationProvince');
    const locationCity = make('locationCity');
    const locationBarangay = make('locationBarangay');
    for (const select of [locationProvince, locationCity, locationBarangay]) {
        select.options = [];
        select.replaceChildren = (...children) => { select.children = children; select.options = children.map(child => ({ value: child.value })); };
    }
    const locationsPanel = make('locationsPanel');
    locationsPanel.hidden = true;
    const page = new Node();
    const pageNodes = {
        '[data-blood-map-status]': bloodMapStatus,
        '[data-blood-map-filters]': form,
        '[data-location-search]': make('locationSearch'),
        '[data-location-status]': make('locationStatus'),
        '[data-location-province]': locationProvince,
        '[data-location-city]': locationCity,
        '[data-location-barangay]': locationBarangay,
        '[data-locations-toggle]': make('locationsToggle'),
        '[data-locations-panel]': locationsPanel,
        '[data-locations-close]': make('locationsClose'),
        '[data-map-refresh]': make('refreshButton'),
        '[data-nearby-toggle]': elements.nearbyButton,
        '[data-nearby-count]': nearbyCount,
        '[data-map-fullscreen]': make('fullMapButton'),
        '[data-map-exit]': make('exitFullMapButton'),
        '[data-map-reset-view]': make('resetViewButton'),
        '[data-map-nearby-slot]': make('nearbySlot'),
        '[data-map-filter-disclosure]': make('filterDisclosure'),
        '[data-match-status]': matchStatus,
        '[data-match-blood-type]': matchBloodType,
        '[data-match-donors]': matchDonors,
        '[data-match-requests]': matchRequests,
        '[data-view-all-offers]': viewAllOffers,
        '[data-view-all-requests]': viewAllRequests,
        '[data-urgency-filter]': make('urgencyFilter'),
        '[data-location-go]': make('locationGo')
    };
    page.querySelector = selector => pageNodes[selector];
    const element = new Node({
        nearbyRadius: '50', defaultZoom: '5.5', showRequests: '1', showOffers: '1', clinicPanel: '0',
        endpoint: '/api/map_data.php', requestHref: '/dashboard.php?page=blood-requests#request-',
        offerHref: '/dashboard.php?page=donation-offers#post-', requestListHref: '/dashboard.php?page=blood-requests',
        offerListHref: '/dashboard.php?page=donation-offers'
    });
    element.closest = () => page;
    const defaultCenter = [12.5, 121.0];
    const mapCalls = [];
    const layer = {
        markers: [], addTo() { return this; }, clearLayers() { this.markers = []; }, zoomToShowLayer(marker, callback) { callback(); }
    };
    const map = {
        zoomControl: { setPosition() {} },
        on() {}, invalidateSize() {}, getMinZoom() { return 4; }, getBoundsZoom() { return 5.5; },
        setView(center, zoom) { mapCalls.push({ method: 'setView', center: [...center], zoom }); },
        fitBounds(points, options) { mapCalls.push({ method: 'fitBounds', points, options }); },
        whenReady(callback) { callback(); }
    };
    const bounds = { contains: point => point[0] >= 4 && point[0] <= 21.7 && point[1] >= 114 && point[1] <= 127.5 };
    const L = {
        latLngBounds: () => bounds,
        point: (x, y) => ({ x, y }),
        map: () => map,
        tileLayer: () => ({ addTo() {} }),
        markerClusterGroup: () => layer,
        divIcon: options => options,
        marker: (point, options) => ({
            point, options, bindPopup() { return this; }, addTo(target) { target.markers.push(this); return this; },
            getLatLng() { return point; }, openPopup() {}
        })
    };
    const request = (id, latitude) => ({ id, type: 'request', status: 'open', blood_type: 'A+', urgency: 'routine', latitude, longitude: 125, province: 'Southern Leyte', city: 'Libagon', location: 'Libagon, Southern Leyte' });
    const records = [request(1, 10.31), request(2, 11.2)];
    const document = {
        readyState: 'complete', visibilityState: 'visible', body: { style: {}, classList: { add() {}, remove() {} } },
        querySelectorAll: () => [element], addEventListener() {},
        createElement: () => new Node(), createComment: () => new Node(), createTextNode: text => ({ textContent: text })
    };
    const window = {
        L, BLifeBloodMatching: matching, location: { href: 'http://localhost/dashboard.php' }, scrollY: 0,
        addEventListener() {}, setTimeout(callback) { callback(); return 1; }, setInterval() { return 1; },
        requestAnimationFrame(callback) { callback(); }, scrollTo() {}
    };
    class MockOption { constructor(text, value) { this.text = text; this.value = value; } }
    const sandbox = {
        window, document, L, Option: MockOption, URL, console,
        fetch: async () => ({ ok: true, json: async () => ({ success: true, data: {
            requests: records, donations: [], has_more: false,
            viewer_location: { latitude: 10.3, longitude: 125, location: 'Libagon, Southern Leyte', location_level: 'municipality' },
            viewer_blood_type: 'A+', unmapped_count: 0, as_of_date: '2026-11-30'
        } }) })
    };
    vm.runInNewContext(fs.readFileSync(require.resolve('../validation/blood-donation-map.js'), 'utf8'), sandbox);
    return { elements, filters, mapCalls, map, layer, defaultCenter, page, window };
}

test('nearby/all toggle repeats in normal and fullscreen views, retaining filters and resetting geography', async () => {
    const h = createMapHarness();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(h.layer.markers.length, 2);
    assert.match(h.elements.bloodMapStatus.textContent, /2 posts shown/);

    h.filters[1].value = 'A+';
    h.filters[0].value = 'request';
    h.elements.form.emit('change', { target: h.filters[0] });
    for (let i = 0; i < 2; i++) {
        h.elements.nearbyButton.click();
        assert.equal(h.elements.nearbyButton.textContent, 'Show All Posts');
        assert.equal(h.elements.nearbyButton.attributes['aria-pressed'], 'true');
        assert.equal(h.layer.markers.length, 1);
        assert.equal(h.filters[0].value, 'request');
        assert.equal(h.filters[1].value, 'A+');
        assert.ok(h.mapCalls.some(call => call.method === 'setView' && call.center[0] === 10.31));

        h.elements.nearbyButton.click();
        assert.equal(h.elements.nearbyButton.textContent, 'Show Nearby');
        assert.equal(h.elements.nearbyButton.attributes['aria-pressed'], 'false');
        assert.equal(h.layer.markers.length, 2);
        assert.deepEqual(h.mapCalls.at(-1).center, h.defaultCenter);
    }

    h.elements.fullMapButton.click();
    assert.equal(h.page.classList.contains('is-fullscreen'), true);
    h.elements.nearbyButton.click();
    assert.equal(h.layer.markers.length, 1);
    h.elements.nearbyButton.click();
    assert.equal(h.layer.markers.length, 2);
    assert.deepEqual(h.mapCalls.at(-1).center, h.defaultCenter);
    h.elements.nearbyButton.click();
    h.elements.resetViewButton.click();
    assert.equal(h.layer.markers.length, 2);
    assert.equal(h.elements.nearbyButton.textContent, 'Show Nearby');
    assert.deepEqual(h.mapCalls.at(-1).center, h.defaultCenter);
    assert.equal(h.filters[0].value, 'request');
    assert.equal(h.filters[1].value, 'A+');
    h.elements.exitFullMapButton.click();
    assert.equal(h.page.classList.contains('is-fullscreen'), false);
});
