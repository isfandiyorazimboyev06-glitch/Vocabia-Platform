import { ref } from 'vue';

// PRD §6 sound: three slots (in-game loop, fail, win), MP3 files in resources/sounds
// (Q14). Files are picked up by name, so a missing file is simply skipped and replacing
// one needs no code change. Mute is remembered per device in localStorage, wrapped in
// try/catch (private mode, blocked storage).

export type SoundSlot = 'game-loop' | 'fail' | 'win';

const files = import.meta.glob<string>('../../sounds/*.mp3', {
    eager: true,
    query: '?url',
    import: 'default',
});

const MUTE_KEY = 'vocabia.sound-muted';

function urlFor(slot: SoundSlot): string | null {
    const entry = Object.entries(files).find(([path]) =>
        path.endsWith(`/${slot}.mp3`),
    );

    return entry ? entry[1] : null;
}

function readMuted(): boolean {
    try {
        return window.localStorage.getItem(MUTE_KEY) === '1';
    } catch {
        return false;
    }
}

const muted = ref(false);
const players = new Map<SoundSlot, HTMLAudioElement>();
let initialised = false;
let unlocked = false;
// The game loop should be running (even while muted), so unmuting can resume it.
let loopWanted = false;

function player(slot: SoundSlot): HTMLAudioElement | null {
    if (typeof window === 'undefined') {
        return null;
    }

    const existing = players.get(slot);

    if (existing) {
        return existing;
    }

    const url = urlFor(slot);

    if (url === null) {
        return null;
    }

    const audio = new Audio(url);
    audio.loop = slot === 'game-loop';
    audio.volume = slot === 'game-loop' ? 0.5 : 0.8;
    players.set(slot, audio);

    return audio;
}

function play(slot: SoundSlot): void {
    if (slot === 'game-loop') {
        loopWanted = true;
    }

    const audio = player(slot);

    if (audio === null || muted.value) {
        return;
    }

    audio.currentTime = 0;
    // Autoplay can still be refused (e.g. no user gesture yet): sound is optional.
    audio.play().catch(() => {});
}

function stop(slot: SoundSlot): void {
    if (slot === 'game-loop') {
        loopWanted = false;
    }

    const audio = players.get(slot);

    if (audio) {
        audio.pause();
        audio.currentTime = 0;
    }
}

function stopAll(): void {
    loopWanted = false;
    players.forEach((audio) => {
        audio.pause();
        audio.currentTime = 0;
    });
}

function setMuted(value: boolean): void {
    muted.value = value;

    try {
        window.localStorage.setItem(MUTE_KEY, value ? '1' : '0');
    } catch {
        // Not remembered on this device; the toggle still works for this page.
    }

    if (value) {
        players.forEach((audio) => audio.pause());
    } else if (loopWanted) {
        play('game-loop');
    }
}

/**
 * Call inside a user gesture (the Start click or Enter). Some browsers (iOS Safari) only
 * let an audio element play later if it was first played during a gesture, so each slot
 * is started silently and stopped again.
 */
function unlock(): void {
    if (unlocked || typeof window === 'undefined') {
        return;
    }

    unlocked = true;
    (['game-loop', 'fail', 'win'] as const).forEach((slot) => {
        const audio = player(slot);

        if (audio === null) {
            return;
        }

        audio.muted = true;
        audio
            .play()
            .then(() => {
                // Leave the loop alone if the run already started it for real.
                if (!(slot === 'game-loop' && loopWanted)) {
                    audio.pause();
                    audio.currentTime = 0;
                }
            })
            .catch(() => {})
            .finally(() => {
                audio.muted = false;
            });
    });
}

export function useSounds() {
    // Read the stored preference once, on the client.
    if (!initialised && typeof window !== 'undefined') {
        initialised = true;
        muted.value = readMuted();
    }

    return { muted, play, stop, stopAll, setMuted, unlock };
}
