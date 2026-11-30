/* Potential red-cell matches only; clinical typing and crossmatching remain required.
 * Reference: https://www.rch.org.au/bloodtrans/about_blood_products/Blood_Groups_and_Compatibilities/
 */
(function (root) {
    'use strict';
    const recipients = Object.freeze({
        'O-': ['O-', 'O+', 'A-', 'A+', 'B-', 'B+', 'AB-', 'AB+'],
        'O+': ['O+', 'A+', 'B+', 'AB+'],
        'A-': ['A-', 'A+', 'AB-', 'AB+'],
        'A+': ['A+', 'AB+'],
        'B-': ['B-', 'B+', 'AB-', 'AB+'],
        'B+': ['B+', 'AB+'],
        'AB-': ['AB-', 'AB+'],
        'AB+': ['AB+']
    });
    function normalizeType(value) { return String(value || '').trim().toUpperCase(); }
    function compatible(donor, recipient) {
        return Object.hasOwn(recipients, normalizeType(donor)) && recipients[normalizeType(donor)].includes(normalizeType(recipient));
    }
    function validPoint(point) {
        return point && ['latitude', 'longitude'].every(key => point[key] !== null && point[key] !== '' && Number.isFinite(Number(point[key])))
            && Math.abs(Number(point.latitude)) <= 90 && Math.abs(Number(point.longitude)) <= 180;
    }
    function distanceKm(from, to) {
        if (!validPoint(from) || !validPoint(to)) return Infinity;
        const radians = value => value * Math.PI / 180;
        const dLat = radians(Number(to.latitude) - Number(from.latitude));
        const dLng = radians(Number(to.longitude) - Number(from.longitude));
        const a = Math.min(1, Math.max(0, Math.sin(dLat / 2) ** 2
            + Math.cos(radians(Number(from.latitude))) * Math.cos(radians(Number(to.latitude))) * Math.sin(dLng / 2) ** 2));
        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }
    // Items have already passed the authenticated map API's publication,
    // account, and configured expiration checks. Dates use the database's day.
    function findMatches(items, options) {
        const bloodType = normalizeType(options.bloodType);
        const radius = Number(options.radius);
        if (!Object.hasOwn(recipients, bloodType) || !['donation', 'request'].includes(options.matchType)
            || ![10, 25, 50, 100].includes(radius) || !validPoint(options.viewerLocation)) return [];
        const seen = new Set();
        const matches = [];
        for (const item of items) {
            if (item.type !== options.matchType || (item.type === 'request' ? item.status !== 'open' : item.status !== 'available')) continue;
            if (item.type === 'request' && options.showRequests === false) continue;
            if (item.type === 'donation' && options.showOffers === false) continue;
            const lastDate = item.type === 'request' ? item.needed_by : item.available_date;
            if (options.today && lastDate && lastDate < options.today) continue;
            const itemType = normalizeType(item.blood_type);
            const isCompatible = item.type === 'donation' ? compatible(itemType, bloodType) : compatible(bloodType, itemType);
            if (!isCompatible) continue;
            const distance = distanceKm(options.viewerLocation, item);
            const key = `${item.type}:${item.id}`;
            if (distance > radius || seen.has(key)) continue;
            seen.add(key);
            matches.push({ item, distance, exact: itemType === bloodType });
        }
        return matches.sort((a, b) => Number(b.exact) - Number(a.exact) || a.distance - b.distance || Number(a.item.id) - Number(b.item.id));
    }
    const api = Object.freeze({ compatible, distanceKm, findMatches });
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.BLifeBloodMatching = api;
})(typeof window === 'undefined' ? globalThis : window);
