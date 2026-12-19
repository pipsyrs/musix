// Helpers shared by the player and the device switcher.

// Translated strings from the server (lang/*/player.php).
let strings = {};
export const setStrings = (s) => { strings = s || {}; };
export const t = (key, params = {}) => Object.entries(params)
    .reduce((text, [k, v]) => text.replaceAll(`:${k}`, v), strings[key] ?? key);

export const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

export const getJson = async (url) => {
    const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
};

export const sendJson = async (method, url, body = null, fallback = 'playlist_failed') => {
    const res = await fetch(url, {
        method,
        headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: body ? JSON.stringify(body) : null,
    });
    const data = await res.json().catch(() => ({}));
    if (res.status === 429) throw new Error(t('too_fast'));
    if (!res.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || t(fallback));
    return data;
};

// A queue entry from storage or another device: known fields only, links on this site, https pictures.
export function cleanTrack(track) {
    if (!track || typeof track !== 'object' || !/^\d{1,20}$/.test(String(track.id)) || typeof track.title !== 'string') return null;
    const text = (v) => (typeof v === 'string' ? v.slice(0, 300) : '');
    const https = (v) => (typeof v === 'string' && v.length <= 500 && /^https:\/\//i.test(v) ? v : null);
    const local = (v) => {
        if (typeof v !== 'string' || v.length > 500) return null;
        try {
            const u = new URL(v, location.origin);
            return u.origin === location.origin ? u.href : null;
        } catch {
            return null;
        }
    };
    const duration = Number(track.duration);
    return {
        id: String(track.id),
        title: text(track.title),
        artist: text(track.artist),
        artwork: https(track.artwork),
        artworkLarge: https(track.artworkLarge) || https(track.artwork),
        duration: Number.isFinite(duration) ? Math.max(0, Math.min(86400, Math.round(duration))) : 0,
        url: local(track.url),
        artistUrl: local(track.artistUrl),
        ...(track.auto === true && { auto: true }), // picked by autoplay, not by the listener
    };
}
