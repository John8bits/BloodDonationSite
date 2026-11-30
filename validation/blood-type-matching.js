/* Exact ABO/Rh post matching only. This is not clinical compatibility advice. */
(function (root) {
    'use strict';
    const bloodTypes = new Set(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']);
    function normalizeType(value) { return String(value || '').trim().toUpperCase(); }
    function compatible(first, second) {
        const a = normalizeType(first);
        const b = normalizeType(second);
        return bloodTypes.has(a) && bloodTypes.has(b) && a === b;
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
    function nearbyPosts(items, type, bloodType, center, radius, excludedIds = new Set()) {
        const byId = new Map();
        if (!validPoint(center)) return [];
        for (const item of items) {
            if (item.type !== type || item.is_owner || (type === 'request' ? item.status !== 'open' : item.status !== 'available')) continue;
            if (!compatible(item.blood_type, bloodType) || excludedIds.has(String(item.id))) continue;
            const distance = distanceKm(center, item);
            if (distance > radius) continue;
            const key = String(item.id);
            const existing = byId.get(key);
            if (!existing || distance < existing.distance) byId.set(key, { item, distance });
        }
        return [...byId.values()].sort((a, b) => a.distance - b.distance || Number(a.item.id) - Number(b.item.id));
    }
    function findPanelMatches(items, options) {
        const role = options.role;
        const radius = Number(options.radius ?? 50);
        const requests = [];
        const donors = [];
        if (!['user', 'clinic'].includes(role) || radius !== 50 || options.showRequests === false && options.showOffers === false) return { donors, requests };
        const activeOwnRequests = items.filter(item => item.type === 'request' && item.is_owner && item.status === 'open');
        const availableOwnOffers = items.filter(item => item.type === 'donation' && item.is_owner && item.status === 'available');
        const addMatches = (destination, bases, type, getBloodType, excludedIds) => {
            const byId = new Map();
            for (const base of bases) {
                for (const match of nearbyPosts(items, type, getBloodType(base), base, radius, excludedIds)) {
                    const key = String(match.item.id);
                    const previous = byId.get(key);
                    if (!previous || match.distance < previous.distance) byId.set(key, match);
                }
            }
            destination.push(...[...byId.values()].sort((a, b) => a.distance - b.distance || Number(a.item.id) - Number(b.item.id)));
        };
        if (role === 'user') {
            if (options.showOffers !== false) {
                addMatches(donors, activeOwnRequests, 'donation', base => base.blood_type,
                    new Set(items.filter(item => item.type === 'donation' && item.is_owner).map(item => String(item.id))));
            }
            if (options.showRequests !== false && bloodTypes.has(normalizeType(options.bloodType))) {
                requests.push(...nearbyPosts(items, 'request', options.bloodType, options.viewerLocation, radius,
                    new Set(items.filter(item => item.type === 'request' && item.is_owner).map(item => String(item.id)))));
            }
        } else {
            if (options.showOffers !== false) {
                addMatches(donors, activeOwnRequests, 'donation', base => base.blood_type,
                    new Set(availableOwnOffers.map(item => String(item.id))));
            }
            if (options.showRequests !== false) {
                addMatches(requests, availableOwnOffers, 'request', base => base.blood_type,
                    new Set(activeOwnRequests.map(item => String(item.id))));
            }
        }
        return { donors, requests };
    }
    const api = Object.freeze({ compatible, distanceKm, findPanelMatches });
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.BLifeBloodMatching = api;
})(typeof window === 'undefined' ? globalThis : window);
