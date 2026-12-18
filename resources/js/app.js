import '@fontsource-variable/big-shoulders-display';
import '@fontsource-variable/hanken-grotesk';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import player, { formatTime } from './player';

Alpine.store('player', player());
Alpine.magic('fmt', () => formatTime);

// Lyrics block on the track page; shares the player's fetch + cache.
Alpine.data('trackLyrics', (track) => ({
    lines: null,
    plain: null,
    loading: true,
    async init() {
        const data = await this.$store.player.fetchLyrics(track.id);
        this.lines = data.synced;
        this.plain = data.plain;
        this.loading = false;
    },
    get active() {
        const p = this.$store.player;
        if (!this.lines || !p.isCurrent(track.id)) return -1;
        let found = -1;
        for (let i = 0; i < this.lines.length && this.lines[i][0] <= p.time + 0.25; i++) found = i;
        return found;
    },
}));

// Third-party CDNs sometimes fail: hide broken images, the placeholder background shows instead.
document.addEventListener('error', (e) => {
    if (e.target instanceof HTMLImageElement) e.target.style.visibility = 'hidden';
}, true);

Livewire.start();
