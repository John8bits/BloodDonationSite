// Run with: node --test tools/test_blood_type_matching.cjs
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { compatible, distanceKm, findMatches } = require('../validation/blood-type-matching.js');

// Independent recipient-to-donor expectations cover all 64 directional pairs.
const donorsFor = {
    'O-': ['O-'], 'O+': ['O-', 'O+'],
    'A-': ['O-', 'A-'], 'A+': ['O-', 'O+', 'A-', 'A+'],
    'B-': ['O-', 'B-'], 'B+': ['O-', 'O+', 'B-', 'B+'],
    'AB-': ['O-', 'A-', 'B-', 'AB-'],
    'AB+': ['O-', 'O+', 'A-', 'A+', 'B-', 'B+', 'AB-', 'AB+']
};
const bloodTypes = Object.keys(donorsFor);
const origin = { latitude: 10.3, longitude: 124.98 };
const today = '2026-11-30';
const pointNorth = km => ({ latitude: origin.latitude + km / 6371 * 180 / Math.PI, longitude: origin.longitude });
const post = (id, bloodType = 'O-', extra = {}) => ({ id, type: 'donation', blood_type: bloodType, status: 'available', ...origin, ...extra });
const options = extra => ({ bloodType: 'A+', matchType: 'donation', radius: 50, viewerLocation: origin, today, ...extra });

test('all 64 red-cell donor/recipient combinations', () => {
    for (const recipient of bloodTypes) for (const donor of bloodTypes) {
        assert.equal(compatible(donor, recipient), donorsFor[recipient].includes(donor), `${donor} -> ${recipient}`);
    }
    assert.equal(compatible(' o- ', ' ab+ '), true);
    for (const invalid of ['', 'A', 'O positive', '__proto__', null, 'C+']) {
        assert.equal(compatible(invalid, 'AB+'), false);
        assert.equal(compatible('O-', invalid), false);
    }
});

test('Find Donors and Find Blood Requests reverse the compatibility direction correctly for every type', () => {
    const offers = bloodTypes.map((blood, i) => post(i + 1, blood));
    const requests = bloodTypes.map((blood, i) => post(i + 1, blood, { type: 'request', status: 'open', needed_by: today }));
    for (const bloodType of bloodTypes) {
        const donors = findMatches(offers, options({ bloodType }));
        assert.deepEqual(donors.map(row => row.item.blood_type).sort(), [...donorsFor[bloodType]].sort());
        const recipients = findMatches(requests, options({ bloodType, matchType: 'request' }));
        assert.deepEqual(recipients.map(row => row.item.blood_type).sort(), bloodTypes.filter(type => donorsFor[type].includes(bloodType)).sort());
        assert.equal(donors.filter(row => row.exact).length, 1);
        assert.equal(recipients.filter(row => row.exact).length, 1);
    }
});

test('Haversine distances and each supported radius boundary', () => {
    assert.equal(distanceKm(origin, origin), 0);
    assert.ok(Math.abs(distanceKm({ latitude: 0, longitude: 0 }, { latitude: 0, longitude: 1 }) - 111.1949266) < 0.00001);
    for (const radius of [10, 25, 50, 100]) {
        const inside = post(1, 'O-', pointNorth(radius - .001));
        const outside = post(2, 'O-', pointNorth(radius + .001));
        assert.ok(Math.abs(distanceKm(origin, inside) - (radius - .001)) < 1e-8);
        assert.deepEqual(findMatches([inside, outside], options({ radius })).map(row => row.item.id), [1]);
    }
    assert.equal(distanceKm(null, origin), Infinity);
    assert.equal(distanceKm(origin, { latitude: null, longitude: 120 }), Infinity);
    assert.equal(distanceKm(origin, { latitude: 91, longitude: 120 }), Infinity);
});

test('unavailable, completed, cancelled, fulfilled, expired, wrong-type and unmapped posts are excluded', () => {
    const offers = [post(1), post(2, 'O-', { status: 'unavailable' }), post(3, 'O-', { status: 'completed' }),
        post(4, 'O-', { available_date: '2026-11-29' }), post(5, 'O-', { latitude: '' }), post(6, 'B+'),
        post(7, 'O-', { type: 'request', status: 'open', needed_by: today })];
    assert.deepEqual(findMatches(offers, options()).map(row => row.item.id), [1]);
    const requests = ['open', 'fulfilled', 'cancelled', 'expired', 'inactive'].map((status, i) => post(i + 1, 'A+', { type: 'request', status, needed_by: today }));
    requests.push(post(9, 'A+', { type: 'request', status: 'open', needed_by: '2026-11-29' }));
    assert.deepEqual(findMatches(requests, options({ matchType: 'request' })).map(row => row.item.id), [1]);
});

test('exact matches sort first, then distance; member and clinic posts are retained without duplicates', () => {
    const member = post(1, 'O-', { publisher_type: 'user', ...pointNorth(1) });
    const clinic = post(2, 'A+', { publisher_type: 'clinic', ...pointNorth(20) });
    const nearestExact = post(3, 'A+', { publisher_type: 'user', ...pointNorth(2) });
    const results = findMatches([member, clinic, nearestExact, member], options());
    assert.deepEqual(results.map(row => row.item.id), [3, 2, 1]);
    assert.deepEqual(results.map(row => row.exact), [true, true, false]);
});

test('invalid searches, missing saved location, and disabled map visibility produce no matches', () => {
    for (const overrides of [{ bloodType: 'invalid' }, { matchType: 'all' }, { radius: 200 }, { viewerLocation: null }, { showOffers: false }]) {
        assert.deepEqual(findMatches([post(1)], options(overrides)), []);
    }
    assert.deepEqual(findMatches([post(1, 'A+', { type: 'request', status: 'open' })], options({ matchType: 'request', showRequests: false })), []);
});

test('matching does not mutate public locations or input records', () => {
    const offer = Object.freeze(post(1, 'O-', { location: 'Public municipality', coordinate_source: 'municipality_centroid' }));
    const result = findMatches(Object.freeze([offer]), options())[0];
    assert.equal(result.item, offer);
    assert.equal(result.item.latitude, origin.latitude);
});
