// Global player state. Lives outside Livewire so playback survives wire:navigate.
// Two engines: the official YouTube embed (full track) and Deezer's 30 s preview (<audio>).
import { cleanTrack, csrf, getJson, sendJson, setStrings, t } from './shared';
import { deviceMethods, deviceState } from './devices';

const STORAGE_KEY = 'musix:player:v2';
const DEFAULT_ACCENT = [217, 164, 65];
const QUEUE_MAX = 300;
const RETRY_MS = 15000;
const YT_STATE = { ENDED: 0, PLAYING: 1, PAUSED: 2, BUFFERING: 3 };

// Non-reactive engine objects: kept out of Alpine's proxies on purpose.
let audio = null;
let yt = null;
let ytApi = null;
let pollTimer = null;
let loadToken = 0;
let preview = null;
let videos = []; // remaining official videos to try for the current track
let videoId = null;
const lyricsCache = new Map();

// Background playback: mobile browsers (or the embed) may pause a video when the page is hidden.
let userPaused = false; // the listener asked for the pause: never undo it
let backgroundRetries = 0;
let resumeOnShow = false;
let kickTimer = null;

// Autoplay: songs to carry on with when the queue runs out, fetched while its last song plays.
let more = { after: null, songs: null };
let failures = 0; // songs in a row that could not be played

const readBoot = () => {
    try {
        return JSON.parse(document.getElementById('musix-boot')?.textContent || '{}');
    } catch {
        return {};
    }
};
export function formatTime(sec) {
    if (!Number.isFinite(sec) || sec < 0) sec = 0;
    return `${Math.floor(sec / 60)}:${String(Math.floor(sec % 60)).padStart(2, '0')}`;
}

export default () => ({
    queue: [],
    index: -1,
    loadedId: null, // track whose source is loaded in an engine
    mode: null, // 'video' | 'preview' | null
    playing: false,
    loading: false,
    time: 0,
    duration: 0,
    resumeAt: 0,
    volume: 0.8,
    muted: false,
    shuffle: false,
    repeat: 'off', // off | all | one
    heard: [], // ids played from this queue, so shuffle plays each song once
    expanded: false,
    panel: 'lyrics', // lyrics | queue
    auth: false,
    verified: false,
    youtube: false,
    videoHidden: false, // floating video dock tucked away (still shown on the now-playing screen)
    urls: {},
    saved: new Set(),
    lyrics: { id: null, loading: false, synced: null, plain: null },
    toastText: '',
    accent: DEFAULT_ACCENT,
    picker: { open: false, track: null, loading: false, busy: false, lists: [], name: '', error: '' },
    lyricsFollow: true, // lyrics scroll with the song until the listener scrolls them
    _toastTimer: null,
    ...deviceState(),
    ...deviceMethods,

    init() {
        const boot = readBoot();
        this.auth = !!boot.auth;
        this.verified = !!boot.verified;
        this.youtube = !!boot.youtube;
        setStrings(boot.strings);
        this.urls = boot.urls || {};
        this.saved = new Set(boot.saved || []);
        this.restore();
        this.bindKeys();
        this.bindMediaSession();
        window.addEventListener('beforeunload', () => this.persist());
        document.addEventListener('visibilitychange', () => this.onVisibility());
        // Livewire components send `$this->dispatch('toast', message: ...)`.
        window.addEventListener('toast', (e) => e.detail?.message && this.toast(e.detail.message));
        window.addEventListener('resize', () => this.syncDock());
        // wire:navigate swaps <html> attributes: re-apply what the player owns.
        document.addEventListener('livewire:navigated', () => this.syncDocument());
        if (boot.flash) setTimeout(() => this.toast(boot.flash), 300);
        this.initDevices();
    },

    // ---------- Getters ----------
    get current() {
        return this.queue[this.index] || null;
    },
    get progress() {
        return this.duration ? Math.min(100, (this.time / this.duration) * 100) : 0;
    },
    get activeLine() {
        const lines = this.lyrics.synced;
        if (!lines?.length || this.lyrics.id !== this.current?.id) return -1;
        let lo = 0, hi = lines.length - 1, found = -1;
        while (lo <= hi) {
            const mid = (lo + hi) >> 1;
            if (lines[mid][0] <= this.time + 0.25) { found = mid; lo = mid + 1; } else { hi = mid - 1; }
        }
        return found;
    },
    isCurrent(id) {
        return this.current?.id === id;
    },
    isSaved(id) {
        return this.saved.has(id);
    },

    // ---------- Loading ----------
    async load(autoplay = true, startAt = 0) {
        const track = this.current;
        if (!track) return;
        const token = ++loadToken;
        if (autoplay) userPaused = false;
        if (!this.heard.includes(track.id)) this.heard.push(track.id);

        this.stopEngines();
        this.loadedId = null;
        this.mode = null;
        this.time = startAt;
        this.duration = track.duration || 0;
        this.loading = autoplay;
        this.updateAccent(track);
        this.updateMediaSession(track);
        this.syncDocument();
        if (this.expanded) this.loadLyrics();
        this.persist();

        if (!autoplay) {
            // Restored session: resolve the source only when the user presses play.
            this.resumeAt = startAt;
            return;
        }

        let source;
        try {
            source = await getJson(`${this.urls.play}/${track.id}${track.auto ? '?auto=1' : ''}`);
        } catch (e) {
            if (token !== loadToken) return;
            return this.onError(e.message === '429' ? t('too_many_requests') : null);
        }
        if (token !== loadToken) return; // a newer track was picked meanwhile

        this.loadedId = track.id;
        preview = source.preview;
        videos = this.youtube ? [...(source.videos || [])] : [];
        if (videos.length) {
            await this.startVideo(videos.shift(), startAt, token);
        } else if (source.preview) {
            this.startPreview(source.preview);
            if (this.youtube) this.toast(t('preview_only'));
        } else {
            this.onError();
        }
    },

    async startVideo(id, startAt, token) {
        this.mode = 'video';
        this.syncDocument();
        videoId = id;
        try {
            const player = await this.ytPlayer();
            if (token !== loadToken) return;
            player.setVolume(this.muted ? 0 : Math.round(this.volume * 100));
            player.loadVideoById({ videoId: id, startSeconds: startAt || 0 });
            this.startPolling();
            this.watchVideoStart(token);
        } catch {
            this.fallbackToPreview();
        }
    },

    startPreview(url) {
        this.mode = 'preview';
        this.syncDocument();
        const a = this.audioEl();
        a.src = url;
        a.volume = this.muted ? 0 : this.volume;
        a.play().catch((e) => {
            this.loading = false;
            if (e?.name === 'NotAllowedError') this.toast(t('tap_to_play'));
            else if (e?.name !== 'AbortError') this.onError();
        });
    },

    fallbackToPreview() {
        if (preview && this.mode !== 'preview') {
            this.stopEngines();
            this.startPreview(preview);
        } else {
            this.onError();
        }
    },

    stopEngines() {
        clearInterval(pollTimer);
        clearTimeout(kickTimer);
        if (audio) { audio.pause(); audio.removeAttribute('src'); audio.load(); }
        try { yt?.stopVideo?.(); } catch { /* not ready */ }
        this.playing = false;
    },

    // ---------- Engines ----------
    audioEl() {
        if (audio) return audio;
        audio = new Audio();
        audio.preload = 'auto';
        const mine = () => this.mode === 'preview';
        audio.addEventListener('timeupdate', () => { if (mine()) this.time = audio.currentTime; });
        audio.addEventListener('durationchange', () => { if (mine() && Number.isFinite(audio.duration)) this.duration = audio.duration; });
        audio.addEventListener('playing', () => { if (mine()) this.markPlaying(); });
        audio.addEventListener('pause', () => { if (mine()) { this.playing = false; this.syncMediaState(); } });
        audio.addEventListener('waiting', () => { if (mine()) this.loading = true; });
        audio.addEventListener('ended', () => { if (mine()) this.onEnded(); });
        audio.addEventListener('error', () => { if (mine() && audio.getAttribute('src')) this.onError(); });
        return audio;
    },

    loadYouTubeApi() {
        ytApi ??= new Promise((resolve, reject) => {
            if (window.YT?.Player) return resolve();
            const prev = window.onYouTubeIframeAPIReady;
            window.onYouTubeIframeAPIReady = () => { prev?.(); resolve(); };
            const s = document.createElement('script');
            s.src = 'https://www.youtube.com/iframe_api';
            s.nonce = document.querySelector('script[nonce]')?.nonce || '';
            s.onerror = () => { ytApi = null; reject(new Error('youtube api')); };
            document.head.appendChild(s);
        });
        return ytApi;
    },

    async ytPlayer() {
        await this.loadYouTubeApi();
        if (yt) return yt;
        if (!document.getElementById('yt-player')) {
            document.querySelector('#video-dock .video-frame')?.replaceChildren(Object.assign(document.createElement('div'), { id: 'yt-player' }));
        }
        return new Promise((resolve) => {
            yt = new window.YT.Player('yt-player', {
                host: 'https://www.youtube-nocookie.com',
                width: '100%',
                height: '100%',
                playerVars: { playsinline: 1, rel: 0, controls: 0, disablekb: 1, iv_load_policy: 3, origin: location.origin },
                events: {
                    onReady: () => resolve(yt),
                    onStateChange: (e) => this.onVideoState(e.data),
                    onError: (e) => this.onVideoError(e.data),
                },
            });
        });
    },

    // 100/101/150: removed, or the owner blocks playback outside YouTube.
    onVideoError(code) {
        if (this.mode !== 'video') return;
        const track = this.current;
        if ([100, 101, 150].includes(code) && track && videoId) {
            fetch(`${this.urls.play}/${track.id}/rejected`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Content-Type': 'application/json', Accept: 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ video: videoId }),
            }).catch(() => {});
        }
        // After an error the embed ignores new videos, so start from a fresh player.
        try { yt?.destroy(); } catch { /* already gone */ }
        yt = null;
        const next = videos.shift();
        if (next) return this.startVideo(next, Math.floor(this.time) || 0, loadToken);
        this.toast(t('embed_blocked'));
        this.fallbackToPreview();
    },

    onVideoState(state) {
        if (this.mode !== 'video') return;
        if (state === YT_STATE.PLAYING) return this.markPlaying();
        if (state === YT_STATE.PAUSED) {
            // Paused while the page is hidden and not by the listener: the browser did it. Resume.
            if (document.hidden && !userPaused && backgroundRetries < 3) {
                backgroundRetries++;
                resumeOnShow = true;
                setTimeout(() => { try { yt?.playVideo(); } catch { /* gone */ } }, 300);
                return;
            }
            this.playing = false;
        } else if (state === YT_STATE.BUFFERING) this.loading = true;
        else if (state === YT_STATE.ENDED) { this.playing = false; this.onEnded(); }
        this.syncMediaState();
    },

    // Back in view after the browser stopped playback in the background: carry on.
    onVisibility() {
        if (document.hidden) {
            backgroundRetries = 0;
            resumeOnShow = this.playing;
            return;
        }
        const stalled = this.mode === 'video' ? yt?.getPlayerState?.() !== YT_STATE.PLAYING : !!audio?.paused;
        if (resumeOnShow && !userPaused && stalled && this.current && this.loadedId === this.current.id) this.play();
        resumeOnShow = false;
    },

    startPolling() {
        clearInterval(pollTimer);
        let ticks = 0;
        pollTimer = setInterval(() => {
            if (this.mode !== 'video' || !yt?.getCurrentTime) return;
            this.time = yt.getCurrentTime() || 0;
            const d = yt.getDuration?.();
            if (d) this.duration = d;
            // The embed does not always report a pause it did not cause (Safari minimised,
            // screen locked): follow its real state so the play button keeps working.
            const st = yt.getPlayerState?.();
            if (st === YT_STATE.PLAYING && !this.playing) this.markPlaying();
            else if (st === YT_STATE.PAUSED && this.playing && !(document.hidden && resumeOnShow)) { this.playing = false; this.syncMediaState(); }
            if (++ticks % 4 === 0) this.syncMediaPosition();
        }, 250);
    },

    markPlaying() {
        const started = !this.playing;
        this.playing = true;
        this.loading = false;
        clearTimeout(kickTimer);
        this.syncMediaState();
        failures = 0;
        if (started) this.claimPlayback();
        if (started && this.repeat === 'off' && !this.upcoming().length) this.fetchMore(this.current?.id);
    },

    // Is the engine really playing? `playing` can lag behind when the browser paused it.
    enginePlaying() {
        if (this.loadedId !== this.current?.id) return false;
        if (this.mode === 'video') return [YT_STATE.PLAYING, YT_STATE.BUFFERING].includes(yt?.getPlayerState?.());
        if (this.mode === 'preview') return !!audio && !audio.paused;
        return false;
    },

    // Safari may ignore play on an embed it suspended (window minimised, screen locked):
    // reload the video where it was, and if that fails too, show it as paused so a tap restarts it.
    watchVideoStart(token, reloaded = false, waited = 0) {
        clearTimeout(kickTimer);
        kickTimer = setTimeout(() => {
            if (token !== loadToken || userPaused || this.mode !== 'video' || !yt?.getPlayerState) return;
            const st = yt.getPlayerState();
            if (st === YT_STATE.PLAYING || st === YT_STATE.ENDED) return;
            // Still loading (-1 = not started yet, e.g. on a slow network): give it time.
            if ((st === YT_STATE.BUFFERING && waited < 20000) || (st === -1 && waited < 5000)) return this.watchVideoStart(token, reloaded, waited + 2500);
            if (!reloaded && videoId) {
                try { yt.loadVideoById({ videoId, startSeconds: Math.floor(this.time) || 0 }); } catch { /* gone */ }
                return this.watchVideoStart(token, true, waited + 2500);
            }
            this.loading = false;
            this.playing = false;
            this.syncMediaState();
            if (!document.hidden) this.toast(t('tap_to_play'));
        }, 2500);
    },

    // ---------- Transport ----------
    play() {
        if (!this.current) return;
        userPaused = false;
        if (this.loadedId !== this.current.id) return this.load(true, this.resumeAt || 0);
        if (this.mode === 'video') {
            try { yt?.playVideo(); } catch { /* not ready */ }
            this.watchVideoStart(loadToken);
        } else if (this.mode === 'preview') {
            audio?.play().catch((e) => { if (e?.name === 'NotAllowedError') this.toast(t('tap_to_play')); });
        }
    },

    pause() {
        userPaused = true;
        clearTimeout(kickTimer);
        if (this.mode === 'video') { try { yt?.pauseVideo(); } catch { /* not ready */ } }
        else if (this.mode === 'preview') audio?.pause();
        this.playing = false;
        this.syncMediaState();
    },

    toggle() {
        if (!this.current) return;
        this.enginePlaying() ? this.pause() : this.play();
    },

    // Another device of this account took over: stop here, keep the place in the song.
    yieldPlayback() {
        resumeOnShow = false;
        if (this.playing) return this.pause();
        userPaused = true;
        loadToken++; // drop a source still loading
        this.stopEngines();
        this.loadedId = null;
        this.mode = null;
        this.loading = false;
        this.resumeAt = this.time;
        this.syncDocument();
    },

    seekTo(sec) {
        sec = Math.max(0, Math.min(this.duration || 0, sec));
        this.time = sec;
        if (this.loadedId !== this.current?.id) { this.resumeAt = sec; return; }
        if (this.mode === 'video') yt?.seekTo(sec, true);
        else if (audio) audio.currentTime = sec;
    },

    seekBy(sec) {
        this.seekTo(this.time + sec);
    },

    seekFromEvent(e) {
        const rect = e.currentTarget.getBoundingClientRect();
        this.seekTo(((e.clientX - rect.left) / rect.width) * this.duration);
    },

    seekKey(e) {
        const step = { ArrowLeft: -5, ArrowRight: 5, PageDown: -30, PageUp: 30 }[e.key];
        if (step) { e.preventDefault(); this.seekBy(step); }
    },

    setVolume(v) {
        this.volume = Math.max(0, Math.min(1, Number(v)));
        this.muted = this.volume === 0;
        this.applyVolume();
        this.persist();
    },

    toggleMute() {
        this.muted = !this.muted;
        this.applyVolume();
    },

    applyVolume() {
        const v = this.muted ? 0 : this.volume;
        if (audio) audio.volume = v;
        try { yt?.setVolume?.(Math.round(v * 100)); } catch { /* not ready */ }
    },

    toggleShuffle() {
        this.shuffle = !this.shuffle;
        this.persist();
    },

    cycleRepeat() {
        this.repeat = { off: 'all', all: 'one', one: 'off' }[this.repeat];
        this.persist();
    },

    // ---------- Queue ----------
    playList(tracks, i = 0) {
        if (!Array.isArray(tracks) || !tracks.length) return;
        const picked = tracks[i];
        if (picked && this.isCurrent(picked.id) && this.loadedId === picked.id) return this.toggle();
        this.queue = tracks.slice(0, QUEUE_MAX);
        this.heard = [];
        this.index = Math.min(Math.max(i, 0), this.queue.length - 1);
        this.load(true);
    },

    // A whole list: with shuffle on, it starts from a random song (the rest follow at random too).
    playAll(tracks) {
        if (!Array.isArray(tracks) || !tracks.length) return;
        const start = this.shuffle ? Math.floor(Math.random() * Math.min(tracks.length, QUEUE_MAX)) : 0;
        this.playList(tracks, start);
    },

    // Appends a list after the current queue; starts playing when nothing is loaded.
    enqueue(tracks) {
        if (!Array.isArray(tracks) || !tracks.length) return;
        if (!this.current) return this.playAll(tracks);
        const room = Math.max(0, QUEUE_MAX - this.queue.length);
        const added = tracks.slice(0, room);
        if (!added.length) return this.toast(t('queue_full'));
        this.queue.push(...added);
        this.unhear(added);
        this.persist();
        this.toast(t('added_to_queue', { count: added.length }));
    },

    playTrack(track) {
        this.playList([track], 0);
    },

    playNext(track) {
        if (!this.current) return this.playTrack(track);
        this.queue.splice(this.index + 1, 0, track);
        this.unhear([track]);
        this.toast(t('plays_next', { title: track.title }));
        this.persist();
    },

    jumpTo(i) {
        if (i < 0 || i >= this.queue.length) return;
        this.index = i;
        delete this.queue[i].auto; // now the listener's own choice
        this.load(true);
    },

    // Stops the music and hides the player until the next song is picked.
    close() {
        loadToken++; // drop any source still loading
        this.stopEngines();
        this.queue = [];
        this.heard = [];
        this.index = -1;
        this.loadedId = null;
        this.mode = null;
        this.loading = false;
        this.time = 0;
        this.duration = 0;
        this.resumeAt = 0;
        this.expanded = false;
        resumeOnShow = false;
        this.syncDocument();
        this.persist();
        if ('mediaSession' in navigator) {
            navigator.mediaSession.metadata = null;
            navigator.mediaSession.playbackState = 'none';
        }
    },

    removeAt(i) {
        if (i === this.index) return;
        this.queue.splice(i, 1);
        if (i < this.index) this.index--;
        this.persist();
    },

    next() {
        if (!this.queue.length) return;
        let left = this.upcoming();
        if (!left.length) {
            if (this.repeat === 'off') return this.keepPlaying();
            // Round again.
            this.heard = [this.current?.id];
            left = this.shuffle ? this.upcoming() : [];
        }
        this.index = left.length ? left[Math.floor(Math.random() * left.length)] : 0;
        this.load(true);
    },

    // Positions that can play next: one when in order, every song not heard yet when shuffling.
    upcoming() {
        if (!this.shuffle) return this.index < this.queue.length - 1 ? [this.index + 1] : [];
        return this.queue.map((_, i) => i).filter((i) => i !== this.index && !this.heard.includes(this.queue[i].id));
    },

    // Added again by the listener: shuffle may play these once more.
    unhear(tracks) {
        this.heard = this.heard.filter((id) => !tracks.some((track) => track.id === id));
    },

    // ---------- Autoplay ----------
    fetchMore(id) {
        if (id && more.after !== id) {
            const songs = getJson(`${this.urls.play}/${id}/more`)
                .then((data) => (Array.isArray(data.tracks) ? data.tracks : []).map(cleanTrack).filter(Boolean))
                .catch(() => {
                    if (more.songs === songs) more = { after: null, songs: null }; // try again at the end of the song
                    return [];
                });
            more = { after: id, songs };
        }
        return more.songs;
    },

    // The queue ran out: carry on with random songs that suit this listener.
    async keepPlaying() {
        const token = loadToken;
        this.loading = true;
        const songs = (await this.fetchMore(this.current?.id)) || [];
        if (token !== loadToken) return; // another song was picked, or the player was closed
        more = { after: null, songs: null };
        this.loading = false;
        if (this.upcoming().length) return this.next(); // songs were queued meanwhile

        // Songs not in the queue yet; once those are used up, anything but the latest ones.
        const without = (queue) => songs.filter((s) => !queue.some((q) => q.id === s.id));
        let fresh = without(this.queue);
        if (!fresh.length) fresh = without(this.queue.slice(-5));
        fresh = fresh.slice(0, 10).map((s) => ({ ...s, auto: true }));
        if (!fresh.length) {
            this.heard = [];
            this.index = 0; // no suggestions right now: start the queue again rather than stop
            return this.load(true);
        }

        this.queue = [...this.queue, ...fresh].slice(-QUEUE_MAX); // the oldest songs make room
        this.unhear(fresh);
        this.index = this.queue.length - fresh.length;
        this.toast(t('autoplay'));
        this.load(true);
    },

    prev() {
        if (this.time > 3) return this.seekTo(0);
        this.index = this.index > 0 ? this.index - 1 : this.queue.length - 1;
        this.load(true);
    },

    onEnded() {
        if (this.repeat === 'one') { this.seekTo(0); this.play(); } else { this.next(); }
    },

    // The music never stops by itself: move on to the next song, or wait a little and try again when
    // several songs in a row fail (offline) or we are asked to slow down.
    onError(message = null) {
        this.loading = false;
        this.playing = false;
        failures++;
        if (failures <= 3) this.toast(message || t('cannot_play'));
        const token = loadToken;
        setTimeout(() => {
            if (token !== loadToken || userPaused || !this.current) return; // something else was picked, or paused
            message ? this.load(true, this.time) : this.next();
        }, message || failures > 3 ? RETRY_MS : 1200);
    },

    // ---------- Library ----------
    // Saving needs a verified account: otherwise explain and send the visitor where to fix it.
    needsAccount(what) {
        if (this.auth && this.verified) return false;
        this.toast(t(this.auth ? `verify_to_${what}` : `sign_in_to_${what}`));
        setTimeout(() => (window.location.href = this.auth ? this.urls.verify : this.urls.login), 900);
        return true;
    },

    async toggleSave(track) {
        if (!track || this.needsAccount('save')) return;
        const was = this.saved.has(track.id);
        this.setSaved(track.id, !was); // optimistic
        try {
            const res = await fetch(`${this.urls.library}/${track.id}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const body = await res.json().catch(() => ({}));
            if (res.status === 429) throw new Error(t('too_fast'));
            if (!res.ok) throw new Error(body.message || t('save_failed'));
            this.setSaved(track.id, !!body.saved);
            this.toast(t(body.saved ? 'saved' : 'removed'));
            window.dispatchEvent(new CustomEvent('library-changed'));
        } catch (e) {
            this.setSaved(track.id, was);
            this.toast(e.message);
        }
    },

    setSaved(id, on) {
        const next = new Set(this.saved);
        on ? next.add(id) : next.delete(id);
        this.saved = next;
    },

    // ---------- Playlists ----------
    async openPicker(track) {
        if (!track || this.needsAccount('playlist')) return;
        this.picker = { open: true, track, loading: true, busy: false, lists: [], name: '', error: '' };
        try {
            const data = await getJson(`${this.urls.playlists}?track=${encodeURIComponent(track.id)}`);
            if (this.picker.track?.id === track.id) this.picker.lists = data.playlists || [];
        } catch {
            this.picker.error = t('playlist_failed');
        } finally {
            this.picker.loading = false;
        }
    },

    closePicker() {
        this.picker.open = false;
    },

    async togglePlaylist(list) {
        const track = this.picker.track;
        if (!track || this.picker.busy) return;
        this.picker.busy = true;
        this.picker.error = '';
        try {
            const url = `${this.urls.playlists}/${list.id}/tracks/${track.id}`;
            const data = await sendJson(list.contains ? 'DELETE' : 'POST', url);
            list.contains = !list.contains;
            list.count = data.count;
            this.toast(t(list.contains ? 'added_to_playlist' : 'removed_from_playlist', { name: list.name }));
            window.dispatchEvent(new CustomEvent('playlists-changed'));
        } catch (e) {
            this.picker.error = e.message;
        } finally {
            this.picker.busy = false;
        }
    },

    async createPlaylist() {
        const track = this.picker.track;
        const name = this.picker.name.trim();
        if (!track || !name || this.picker.busy) return;
        this.picker.busy = true;
        this.picker.error = '';
        try {
            const data = await sendJson('POST', this.urls.playlists, { name, track: track.id });
            this.picker.lists = [data.playlist, ...this.picker.lists];
            this.picker.name = '';
            this.toast(t('added_to_playlist', { name: data.playlist.name }));
            window.dispatchEvent(new CustomEvent('playlists-changed'));
        } catch (e) {
            this.picker.error = e.message;
        } finally {
            this.picker.busy = false;
        }
    },

    // ---------- Lyrics ----------
    fetchLyrics(id) {
        if (!lyricsCache.has(id)) {
            lyricsCache.set(id, getJson(`${this.urls.lyrics}/${id}`).catch(() => {
                lyricsCache.delete(id);
                return { synced: null, plain: null };
            }));
        }
        return lyricsCache.get(id);
    },

    async loadLyrics() {
        const id = this.current?.id;
        if (!id || this.lyrics.id === id) return;
        this.lyricsFollow = true;
        this.lyrics = { id, loading: true, synced: null, plain: null };
        const data = await this.fetchLyrics(id);
        if (this.current?.id === id) this.lyrics = { id, loading: false, ...data };
    },

    openPanel(panel) {
        this.panel = panel;
        if (panel === 'lyrics') this.loadLyrics();
    },

    expand(panel = null) {
        this.expanded = true;
        this.lyricsFollow = true;
        if (panel) this.panel = panel;
        this.loadLyrics();
        this.syncDocument();
        // Wait for the overlay to lay out before moving the video into its slot.
        requestAnimationFrame(() => this.syncDock());
        setTimeout(() => this.syncDock(), 320);
    },

    // Keeps the active lyric line in the middle of its box. Only the box scrolls, never the page.
    scrollLyrics(box, force = false) {
        if (!box || !this.lyricsFollow || !box.clientHeight) return;
        const i = String(this.activeLine);
        if (!force && box.dataset.line === i) return; // `time` ticks 4x a second: move only on a new line
        const line = box.querySelector(`[data-line='${i}']`);
        if (!line) return;
        box.dataset.line = i;
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
        box.scrollTo({ top: line.offsetTop - box.clientHeight / 2 + line.offsetHeight / 2, behavior: reduce ? 'auto' : 'smooth' });
    },

    // The listener scrolled the lyrics: stop following until they press "Sync lyrics".
    releaseLyrics() {
        if (this.lyrics.synced?.length) this.lyricsFollow = false;
    },

    syncLyrics(box) {
        this.lyricsFollow = true;
        this.scrollLyrics(box, true);
    },

    collapse() {
        this.expanded = false;
        this.syncDocument();
    },

    // ---------- Video dock ----------
    // The YouTube iframe can't move in the DOM without reloading, so one fixed element
    // is laid over the now-playing slot when expanded, and docked in a corner otherwise.
    syncDock() {
        const dock = document.getElementById('video-dock');
        if (!dock) return;
        const slot = this.expanded && document.querySelector('[data-video-slot]');
        // Only touch what this sets: Alpine's x-show owns `display`.
        if (!slot) { for (const p of ['left', 'top', 'width', 'height', 'right', 'bottom']) dock.style[p] = ''; return; }
        const r = slot.getBoundingClientRect();
        Object.assign(dock.style, { left: `${r.left}px`, top: `${r.top}px`, width: `${r.width}px`, height: `${r.height}px`, right: 'auto', bottom: 'auto' });
    },

    setVideoHidden(hidden) {
        this.videoHidden = !!hidden;
        this.syncDocument();
        this.persist();
    },

    syncDocument() {
        const html = document.documentElement;
        html.classList.toggle('overflow-hidden', this.expanded);
        html.classList.toggle('has-dock', this.mode === 'video' && !this.videoHidden);
        html.classList.toggle('has-remote', !!this.remoteDevice());
        this.applyAccent(this.accent);
        this.syncDock();
    },

    // ---------- Accent colour from artwork ----------
    updateAccent(track) {
        const src = track?.artwork;
        if (!src) return this.applyAccent(DEFAULT_ACCENT);
        const img = new Image();
        img.crossOrigin = 'anonymous'; // Deezer's image CDN sends CORS headers
        img.onload = () => {
            try {
                const c = document.createElement('canvas');
                c.width = c.height = 24;
                const ctx = c.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(img, 0, 0, 24, 24);
                this.applyAccent(pickAccent(ctx.getImageData(0, 0, 24, 24).data));
            } catch {
                this.applyAccent(DEFAULT_ACCENT);
            }
        };
        img.onerror = () => this.applyAccent(DEFAULT_ACCENT);
        img.src = src;
    },

    applyAccent([r, g, b]) {
        this.accent = [r, g, b];
        const root = document.documentElement.style;
        root.setProperty('--accent', `rgb(${r} ${g} ${b})`);
        const lum = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
        root.setProperty('--on-accent', lum > 0.6 ? '#13201A' : '#F3EEDF');
    },

    // ---------- Persistence ----------
    persist() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                queue: this.queue.slice(0, QUEUE_MAX),
                index: this.index,
                time: Math.floor(this.time || 0),
                volume: this.volume,
                shuffle: this.shuffle,
                repeat: this.repeat,
                videoHidden: this.videoHidden,
            }));
        } catch { /* storage full or disabled */ }
    },

    restore() {
        localStorage.removeItem('musix:player'); // v1 queue (old sources)
        try {
            const s = JSON.parse(localStorage.getItem(STORAGE_KEY) || 'null');
            if (!s) return;
            this.volume = typeof s.volume === 'number' ? s.volume : 0.8;
            this.shuffle = !!s.shuffle;
            this.repeat = ['off', 'all', 'one'].includes(s.repeat) ? s.repeat : 'off';
            this.videoHidden = !!s.videoHidden;
            this.queue = Array.isArray(s.queue) ? s.queue.slice(0, QUEUE_MAX).map(cleanTrack).filter(Boolean) : [];
            if (this.queue.length) {
                this.index = Math.min(Math.max(Number(s.index) || 0, 0), this.queue.length - 1);
                this.load(false, Number(s.time) || 0);
            }
        } catch {
            localStorage.removeItem(STORAGE_KEY);
        }
    },

    // ---------- Keyboard & OS media keys ----------
    bindKeys() {
        window.addEventListener('keydown', (e) => {
            const t = e.target;
            if (e.ctrlKey || e.metaKey || e.altKey || t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT', 'BUTTON'].includes(t.tagName)) return;
            if (e.key === ' ' || e.code === 'Space') { e.preventDefault(); this.toggle(); }
            else if (e.key === 'Escape' && this.expanded) this.collapse();
            else if (e.shiftKey && e.key === 'ArrowRight') this.next();
            else if (e.shiftKey && e.key === 'ArrowLeft') this.prev();
        });
    },

    bindMediaSession() {
        if (!('mediaSession' in navigator)) return;
        const ms = navigator.mediaSession;
        ms.setActionHandler('play', () => this.play());
        ms.setActionHandler('pause', () => this.pause());
        ms.setActionHandler('nexttrack', () => this.next());
        ms.setActionHandler('previoustrack', () => this.prev());
        // Lock-screen and notification controls; not every browser supports every action.
        const optional = {
            seekto: (d) => this.seekTo(d.seekTime),
            seekbackward: (d) => this.seekBy(-(d.seekOffset || 10)),
            seekforward: (d) => this.seekBy(d.seekOffset || 10),
            stop: () => this.close(),
        };
        for (const [action, handler] of Object.entries(optional)) {
            try { ms.setActionHandler(action, handler); } catch { /* unsupported */ }
        }
    },

    syncMediaState() {
        if (!('mediaSession' in navigator)) return;
        navigator.mediaSession.playbackState = this.playing ? 'playing' : 'paused';
        this.syncMediaPosition();
    },

    syncMediaPosition() {
        const ms = navigator.mediaSession;
        if (!ms?.setPositionState || !(this.duration > 0)) return;
        try {
            ms.setPositionState({ duration: this.duration, position: Math.min(this.time, this.duration), playbackRate: 1 });
        } catch { /* invalid while loading */ }
    },

    updateMediaSession(track) {
        if (!('mediaSession' in navigator) || !window.MediaMetadata) return;
        navigator.mediaSession.metadata = new MediaMetadata({
            title: track.title,
            artist: track.artist,
            artwork: track.artworkLarge ? [{ src: track.artworkLarge, sizes: '1000x1000' }] : [],
        });
    },

    // ---------- Toast ----------
    toast(text) {
        this.toastText = text;
        clearTimeout(this._toastTimer);
        this._toastTimer = setTimeout(() => (this.toastText = ''), 3200);
    },
});

// Most vivid mid-bright pixel, lifted toward white until readable on the dark felt.
function pickAccent(data) {
    let best = null, bestScore = -1, sr = 0, sg = 0, sb = 0, n = 0;
    for (let i = 0; i < data.length; i += 4) {
        const r = data[i], g = data[i + 1], b = data[i + 2];
        sr += r; sg += g; sb += b; n++;
        const max = Math.max(r, g, b), min = Math.min(r, g, b);
        const score = (max === 0 ? 0 : (max - min) / max) * (1 - Math.abs(max / 255 - 0.7));
        if (score > bestScore) { bestScore = score; best = [r, g, b]; }
    }
    let c = bestScore > 0.18 ? best : [sr / n, sg / n, sb / n];
    const lum = (rgb) => rgb.map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; })
        .reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
    for (let i = 0; i < 12 && lum(c) < 0.3; i++) c = c.map((v) => v + (255 - v) * 0.12);
    return c.map((v) => Math.round(Math.min(255, v)));
}
