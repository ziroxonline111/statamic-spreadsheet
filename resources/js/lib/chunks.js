// Saving many entries at once: one request per chunk, one after the other,
// so no request runs into the server's time limit. Each entry's save takes
// Statamic itself around 20 ms, so 2,000 entries in one request can take longer
// than PHP's usual 30 seconds.

/**
 * Sends the items in chunks and reports each chunk's answer as it arrives.
 * Stops at the first failed request; what was saved before it stays saved.
 *
 * @param {Array} items
 * @param {number} size
 * @param {(chunk: Array) => Promise<any>} send
 * @param {(answer: any, done: number) => void} onChunk
 * @returns {Promise<{ done: number, error: any }>}
 */
export async function inChunks(items, size, send, onChunk) {
    const step = Math.max(1, Math.floor(size) || 1);
    let done = 0;

    for (let i = 0; i < items.length; i += step) {
        const chunk = items.slice(i, i + step);
        let answer;

        try {
            answer = await send(chunk);
        } catch (error) {
            return { done, error };
        }

        done += chunk.length;
        onChunk(answer, done);
    }

    return { done, error: null };
}
