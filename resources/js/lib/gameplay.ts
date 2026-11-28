// Client-side helpers for casual mode (PRD §6): the client shuffles questions and
// options itself and checks answers against the salted hashes.

/** A shuffled copy (Fisher–Yates), using the browser's crypto RNG. */
export function shuffled<T>(items: readonly T[]): T[] {
    const copy = [...items];
    const random = new Uint32Array(1);

    for (let i = copy.length - 1; i > 0; i--) {
        crypto.getRandomValues(random);
        const j = random[0] % (i + 1);
        [copy[i], copy[j]] = [copy[j], copy[i]];
    }

    return copy;
}

/** Lowercase hex SHA-256 of a UTF-8 string (SubtleCrypto; needs HTTPS). */
export async function sha256Hex(text: string): Promise<string> {
    const digest = await crypto.subtle.digest(
        'SHA-256',
        new TextEncoder().encode(text),
    );

    return Array.from(new Uint8Array(digest), (byte) =>
        byte.toString(16).padStart(2, '0'),
    ).join('');
}

export function canHash(): boolean {
    return typeof crypto !== 'undefined' && crypto.subtle !== undefined;
}
