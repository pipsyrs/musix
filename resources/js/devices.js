// "Play on": every signed-in tab checks in every few seconds. The device that started playing last
// is the active one; the others pause and can take the music back or send it elsewhere.
import { cleanTrack, getJson, sendJson, t } from './shared';

const ID_KEY = 'musix:device';

let deviceId = null;
let device = null; // { name, kind }
let timer = null;
let seq = 0; // check-in counter
let claimSeq = 0; // replies to check-ins sent before this one are stale about who plays
let chain = Promise.resolve();
let queued = null; // check-in waiting to be sent: later calls merge into it
let fastUntil = 0; // poll quickly for a while after the user touches the device list
let failedRev = null; // a queue the server refused: don't resend it on every check-in

const sleepTimer = (fn, ms) => { clearTimeout(timer); timer = setTimeout(fn, ms); };

const hash = (text) => {
    let h = 5381;
    for (let i = 0; i < text.length; i++) h = ((h << 5) + h + text.charCodeAt(i)) | 0;
    return (h >>> 0).toString(36);
};

// A readable name for the list, e.g. "Safari · iPhone".
function describe() {
    const ua = navigator.userAgent;
    const iPad = /iPad/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
    const os = /iPhone/.test(ua) ? 'iPhone' : iPad ? 'iPad' : /Android/.test(ua) ? 'Android'
        : /Windows/.test(ua) ? 'Windows' : /CrOS/.test(ua) ? 'Chromebook' : /Mac/.test(ua) ? 'Mac' : /Linux/.test(ua) ? 'Linux' : '';
    const browser = /Edg(e|A|iOS)?\//.test(ua) ? 'Edge' : /OPR\/|Opera/.test(ua) ? 'Opera' : /SamsungBrowser/.test(ua) ? 'Samsung Internet'
        : /Firefox|FxiOS/.test(ua) ? 'Firefox' : /Chrome|CriOS/.test(ua) ? 'Chrome' : /Safari/.test(ua) ? 'Safari' : 'Browser';
    const kind = iPad || (/Android/.test(ua) && !/Mobile/.test(ua)) ? 'tablet' : /iPhone|Android|Mobile/.test(ua) ? 'phone' : 'computer';
    return { name: os ? `${browser} · ${os}` : browser, kind };
}

// crypto.randomUUID only exists on https and localhost.
function uuid4() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    return Array.from(b, (n) => n.toString(16).padStart(2, '0')).join('').replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/, '$1-$2-$3-$4-$5');
}

// One id per tab (sessionStorage): two tabs of one browser are two devices.
function tabId() {
    try {
        let id = sessionStorage.getItem(ID_KEY);
        if (!id || !/^[A-Za-z0-9-]{8,64}$/.test(id)) {
            id = crypto.randomUUID?.() || uuid4();
            sessionStorage.setItem(ID_KEY, id);
        }
        return id;
    } catch {
        return null;
    }
}

export const deviceState = () => ({
    devices: [], // online devices of this account, this one included
    activeDevice: null,
    devicesOpen: false,
    deviceBusy: false,
});

export const deviceMethods = {
    initDevices() {
        if (!this.auth || !this.urls.devices) return;
        deviceId = tabId();
        if (!deviceId) return;
        device = describe();
        document.addEventListener('visibilitychange', () => this.syncDevices());
        window.addEventListener('pageshow', (e) => e.persisted && this.syncDevices());
        window.addEventListener('pagehide', () => {
            const form = new FormData();
            form.append('_token', document.querySelector('meta[name="csrf-token"]')?.content || '');
            form.append('device', deviceId);
            navigator.sendBeacon?.(`${this.urls.devices}/leave`, form);
        });
        this.syncDevices();
    },

    // ---------- Reading ----------
    hasDevices() {
        return this.auth && !!this.urls.devices;
    },
    // The other device that plays the music right now, if any.
    remoteDevice() {
        return this.devices.find((d) => d.active && !d.self) || null;
    },

    // ---------- Check-in ----------
    syncDevices(opts = {}) {
        if (!deviceId) return Promise.resolve();
        if (queued) {
            queued.opts.claim ||= !!opts.claim;
            queued.opts.session ||= !!opts.session;
            return queued.promise;
        }
        const entry = { opts: { claim: !!opts.claim, session: !!opts.session } };
        entry.promise = chain = chain.then(() => {
            queued = null;
            return this.checkIn(entry.opts);
        }).catch(() => {});
        queued = entry;
        return entry.promise;
    },

    async checkIn(opts) {
        clearTimeout(timer);
        const mySeq = ++seq;
        const state = this.deviceSnapshot();
        const body = { device: deviceId, name: device.name, kind: device.kind, claim: opts.claim, state };
        if (opts.session && state.rev && state.rev !== failedRev) body.session = this.sessionSnapshot(state.rev);

        let res = null;
        try {
            res = await sendJson('POST', `${this.urls.devices}/heartbeat`, body, 'transfer_failed');
        } catch {
            if (body.session) failedRev = state.rev;
        }
        if (res) this.applyDevices(res, mySeq);
        if (res?.need_session && !body.session && state.rev !== failedRev) this.syncDevices({ session: true });
        sleepTimer(() => this.syncDevices(), res ? this.syncDelay() : 20000);
    },

    syncDelay() {
        const others = this.devices.length > 1;
        if (Date.now() < fastUntil) return 1500;
        if (this.playing) return others ? 3000 : 6000; // the playing device answers remote buttons
        if (document.hidden) return 15000;
        return others ? 4000 : 8000;
    },

    applyDevices(res, mySeq) {
        if (res.command) this.runCommand(res.command);
        if (mySeq < claimSeq) return; // sent before this device took over: outdated
        this.devices = Array.isArray(res.devices) ? res.devices : [];
        this.activeDevice = res.active || null;
        this.syncDocument();
        if (res.active && res.active !== deviceId && (this.playing || this.loading)) {
            this.yieldPlayback();
            const other = this.devices.find((d) => d.id === res.active);
            if (other) this.toast(t('playing_on', { device: other.name }));
        }
    },

    deviceSnapshot() {
        const c = this.current;
        const clamp = (v) => Math.max(0, Math.min(86400, Number(v) || 0));
        return {
            playing: !!this.playing,
            time: Math.round(clamp(this.time) * 10) / 10,
            duration: clamp(this.duration),
            index: Math.max(0, Math.min(299, this.index)),
            rev: this.queue.length ? hash(JSON.stringify([this.queue.map((q) => q.id), this.shuffle, this.repeat])) : null,
            track: c ? { id: c.id, title: c.title.slice(0, 300), artist: (c.artist || '').slice(0, 300), artwork: cleanTrack(c)?.artwork || null } : null,
        };
    },

    sessionSnapshot(rev) {
        return { rev, shuffle: this.shuffle, repeat: this.repeat, queue: this.queue.slice(0, 300).map(cleanTrack).filter(Boolean) };
    },

    // Local playback started: this device plays now, the others pause at their next check-in.
    claimPlayback() {
        if (!deviceId) return;
        claimSeq = seq + 1;
        this.activeDevice = deviceId;
        this.devices = this.devices.map((d) => ({ ...d, active: d.self }));
        this.syncDocument();
        this.syncDevices({ claim: true });
    },

    runCommand(cmd) {
        if (cmd.action === 'transfer' && cmd.from) return this.pullFrom(cmd.from);
        if (!this.current) return;
        if (cmd.action === 'play') this.play();
        else if (cmd.action === 'pause') this.pause();
        else if (cmd.action === 'next') this.next();
        else if (cmd.action === 'prev') this.prev();
    },

    // ---------- Actions ----------
    openDevices() {
        this.devicesOpen = true;
        fastUntil = Date.now() + 15000;
        this.syncDevices();
    },

    closeDevices() {
        this.devicesOpen = false;
    },

    // Picked in the list: bring the music here, or send it to that device.
    async playOn(target) {
        if (!target || this.deviceBusy) return;
        const active = this.devices.find((d) => d.active);
        if (target.self) {
            if (active && !active.self) return this.pullFrom(active.id, true);
            return this.closeDevices();
        }
        if (target.active) return this.closeDevices();

        const fromHere = !active || active.self;
        if (fromHere && !this.current) return this.toast(t('nothing_playing'));
        this.deviceBusy = true;
        try {
            if (fromHere) {
                this.yieldPlayback();
                await this.syncDevices({ session: true }); // the target reads the queue from the server
            }
            await sendJson('POST', `${this.urls.devices}/command`, { device: deviceId, target: target.id, from: fromHere ? deviceId : active.id, action: 'transfer' }, 'transfer_failed');
            this.activeDevice = target.id;
            this.devices = this.devices.map((d) => ({ ...d, active: d.id === target.id }));
            this.devicesOpen = false;
            this.syncDocument();
            this.toast(t('playing_on', { device: target.name }));
        } catch (e) {
            this.toast(e.message || t('transfer_failed'));
        } finally {
            this.deviceBusy = false;
            fastUntil = Date.now() + 15000;
            sleepTimer(() => this.syncDevices(), 1500);
        }
    },

    // Carries on from where another device is: same queue, song and position.
    async pullFrom(id, byUser = false) {
        if (!/^[A-Za-z0-9-]{8,64}$/.test(String(id))) return;
        this.deviceBusy = true;
        try {
            const data = await getJson(`${this.urls.devices}/${encodeURIComponent(id)}/session`);
            const queue = (Array.isArray(data.session?.queue) ? data.session.queue : []).map(cleanTrack).filter(Boolean).slice(0, 300);
            if (!queue.length) throw new Error('empty');
            let index = Math.max(0, Math.min(queue.length - 1, Number(data.state?.index) || 0));
            const playingId = data.state?.track?.id;
            if (playingId && queue[index].id !== playingId) index = Math.max(0, queue.findIndex((q) => q.id === playingId));
            if (byUser) this.claimPlayback();
            this.queue = queue;
            this.heard = [];
            this.index = index;
            this.shuffle = !!data.session.shuffle;
            this.repeat = ['off', 'all', 'one'].includes(data.session.repeat) ? data.session.repeat : 'off';
            this.devicesOpen = false;
            await this.load(true, Math.floor(Number(data.state?.time) || 0));
        } catch {
            this.toast(t('transfer_failed'));
        } finally {
            this.deviceBusy = false;
        }
    },

    // Play/pause/skip on the device that plays the music.
    async remoteControl(action) {
        const target = this.remoteDevice();
        if (!target || !['play', 'pause', 'next', 'prev'].includes(action)) return;
        try {
            await sendJson('POST', `${this.urls.devices}/command`, { device: deviceId, target: target.id, action }, 'transfer_failed');
            if (action === 'play' || action === 'pause') target.playing = action === 'play';
        } catch (e) {
            this.toast(e.message);
        }
        fastUntil = Date.now() + 10000;
        sleepTimer(() => this.syncDevices(), 1500);
    },
};
