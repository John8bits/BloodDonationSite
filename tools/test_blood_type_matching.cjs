// Run with: node --test tools/test_blood_type_matching.cjs
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { compatible, distanceKm, findPanelMatches } = require('../validation/blood-type-matching.js');

const bloodTypes = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
const origin = { latitude: 10.3, longitude: 124.98 };
const pointNorth = km => ({ latitude: origin.latitude + km / 6371 * 180 / Math.PI, longitude: origin.longitude });
const post = (id, type, bloodType, extra = {}) => ({
    id, type, blood_type: bloodType, status: type === 'request' ? 'open' : 'available',
    latitude: origin.latitude, longitude: origin.longitude, is_owner: false, ...extra
});
const options = extra => ({ role: 'user', bloodType: 'O+', viewerLocation: origin, radius: 50, ...extra });

test('matches only identical valid blood types', () => {
    for (const first of bloodTypes) for (const second of bloodTypes) {
        assert.equal(compatible(first, second), first === second, `${first} / ${second}`);
    }
    assert.equal(compatible(' o- ', 'O-'), true);
    for (const invalid of ['', 'A', 'O positive', '__proto__', null, 'C+']) {
        assert.equal(compatible(invalid, 'AB+'), false);
        assert.equal(compatible('O-', invalid), false);
    }
});

test('member requests use profile type and location; donor offers match active owned requests', () => {
    const items = [
        post(1, 'request', 'O+', { is_owner: true }),
        post(2, 'request', 'O+', { ...pointNorth(8) }),
        post(3, 'request', 'A+', { ...pointNorth(4) }),
        post(4, 'donation', 'O+', { ...pointNorth(7) }),
        post(5, 'donation', 'O-', { ...pointNorth(1) })
    ];
    const matches = findPanelMatches(items, options());
    assert.deepEqual(matches.requests.map(row => row.item.id), [2]);
    assert.deepEqual(matches.donors.map(row => row.item.id), [4]);
});

test('clinic requests match offers to its active requests and nearby requests to its available offers', () => {
    const items = [
        post(1, 'request', 'A-', { is_owner: true }),
        post(2, 'request', 'AB+', { ...pointNorth(5) }),
        post(3, 'request', 'A-', { ...pointNorth(9) }),
        post(4, 'donation', 'A-', { ...pointNorth(2) }),
        post(5, 'donation', 'AB+', { is_owner: true }),
        post(6, 'donation', 'A+', { ...pointNorth(1) })
    ];
    const matches = findPanelMatches(items, options({ role: 'clinic' }));
    assert.deepEqual(matches.donors.map(row => row.item.id), [4]);
    assert.deepEqual(matches.requests.map(row => row.item.id), [2]);
});

test('uses a fixed 50 km radius, sorts by distance, and deduplicates repeated posts', () => {
    const near = post(1, 'request', 'O+', { ...pointNorth(5) });
    const repeated = { ...near, latitude: pointNorth(10).latitude };
    const far = post(2, 'request', 'O+', { ...pointNorth(50.1) });
    const own = post(3, 'request', 'O+', { is_owner: true, ...pointNorth(1) });
    const results = findPanelMatches([far, repeated, near, own], options()).requests;
    assert.deepEqual(results.map(row => row.item.id), [1]);
    assert.ok(Math.abs(results[0].distance - 5) < 0.001);
    assert.deepEqual(findPanelMatches([near], options({ radius: 25 })).requests, []);
});

test('inactive, unavailable, incompatible, hidden, and unmapped posts are excluded', () => {
    const items = [
        post(1, 'request', 'O+', { status: 'fulfilled' }),
        post(2, 'request', 'O+', { status: 'cancelled' }),
        post(3, 'request', 'O+', { latitude: '', longitude: '' }),
        post(4, 'request', 'A+'),
        post(5, 'donation', 'O+', { status: 'unavailable' }),
        post(6, 'donation', 'O+')
    ];
    const matches = findPanelMatches(items, options({ showRequests: false, showOffers: false }));
    assert.deepEqual(matches, { donors: [], requests: [] });
    const user = findPanelMatches(items, options());
    assert.deepEqual(user.requests, []);
    assert.deepEqual(user.donors, []);
});

test('distance calculation handles Earth scale and invalid coordinates safely', () => {
    assert.equal(distanceKm(origin, origin), 0);
    assert.ok(Math.abs(distanceKm({ latitude: 0, longitude: 0 }, { latitude: 0, longitude: 1 }) - 111.1949266) < 0.00001);
    assert.equal(distanceKm(null, origin), Infinity);
    assert.equal(distanceKm(origin, { latitude: null, longitude: 120 }), Infinity);
    assert.equal(distanceKm(origin, { latitude: 91, longitude: 120 }), Infinity);
});
