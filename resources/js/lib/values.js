// Converting between what a cell shows, what a person types or pastes, and
// what is sent to the server (the publish form's value shape).

export function isEmpty(value) {
    return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
}

export function same(a, b) {
    if (isEmpty(a) && isEmpty(b)) return true;
    return JSON.stringify(a) === JSON.stringify(b);
}

const TRUE_WORDS = ['1', 'true', 'yes', 'y', 'on', 'ja', 'x', '✓'];
const FALSE_WORDS = ['0', 'false', 'no', 'n', 'off', 'nej', '', '-', '–'];

function splitList(text) {
    return String(text)
        .split(/\s*[,;|\n]\s*/)
        .map((part) => part.trim())
        .filter((part) => part !== '');
}

/**
 * Turns typed or pasted input into the value for a column.
 * Returns { value, error }.
 */
export function parse(column, input, labels = {}) {
    if (input === undefined) input = null;

    switch (column.kind) {
        case 'number': {
            if (isEmpty(input)) return { value: null };
            const text = String(input).trim().replace(/\s/g, '').replace(',', '.');
            const number = Number(text);
            if (Number.isNaN(number)) return { value: input, error: __('Not a number') };
            if (column.integer && !Number.isInteger(number)) return { value: input, error: __('Must be a whole number') };
            return { value: number };
        }

        case 'toggle': {
            if (typeof input === 'boolean') return { value: input };
            const word = String(input ?? '').trim().toLowerCase();
            if (TRUE_WORDS.includes(word)) return { value: true };
            if (FALSE_WORDS.includes(word)) return { value: false };
            return { value: input, error: __('Use yes or no') };
        }

        case 'options': {
            const options = column.options || [];
            const find = (part) => {
                const lower = String(part).toLowerCase();
                return options.find((o) => o.value.toLowerCase() === lower || o.label.toLowerCase() === lower);
            };

            if (column.multiple) {
                const parts = Array.isArray(input) ? input : splitList(input ?? '');
                const values = [];
                for (const part of parts) {
                    const match = find(part);
                    if (!match) return { value: input, error: __('":value" is not an option', { value: part }) };
                    if (!values.includes(match.value)) values.push(match.value);
                }
                return { value: values };
            }

            if (isEmpty(input)) return { value: null };
            const match = find(Array.isArray(input) ? input[0] : input);
            return match ? { value: match.value } : { value: input, error: __('":value" is not an option', { value: input }) };
        }

        case 'relationship': {
            let ids = Array.isArray(input) ? input.map(String) : splitList(input ?? '');

            // Single-taxonomy term fields accept plain slugs.
            const taxonomies = [].concat(column.taxonomies || []);
            if (column.relationship === 'terms' && taxonomies.length === 1) {
                ids = ids.map((id) => (id.includes('::') ? id : `${taxonomies[0]}::${id}`));
            }

            ids = [...new Set(ids)];

            if (column.max && ids.length > column.max) {
                return { value: ids, error: __('At most :max', { max: column.max }) };
            }

            const known = labels[column.relationship] || {};
            const unknown = ids.filter((id) => known[id]?.missing);
            if (unknown.length) return { value: ids, error: __('Not found: :items', { items: unknown.join(', ') }) };

            return { value: ids };
        }

        case 'date': {
            if (isEmpty(input)) return { value: null };
            let text = String(input).trim();
            // A UTC value from the server or another sheet: show it as local time.
            if (ISO_UTC.test(text)) text = fromServer(column, text);
            const parts = readDate(text);
            const ok = parts && (column.time || parts.h === undefined) && (column.seconds || parts.s === undefined);
            if (!ok) {
                return {
                    value: text,
                    error: column.time ? (column.seconds ? __('Use YYYY-MM-DD HH:MM:SS') : __('Use YYYY-MM-DD HH:MM')) : __('Use YYYY-MM-DD'),
                };
            }
            return { value: dateText(column, parts) };
        }

        default:
            return { value: input === null ? null : String(input) };
    }
}

/** What the cell shows. */
export function display(column, value, labels = {}) {
    if (isEmpty(value)) return '';

    switch (column.kind) {
        case 'toggle':
            return value ? __('Yes') : __('No');

        case 'options': {
            const label = (v) => column.options?.find((o) => o.value === String(v))?.label ?? v;
            return Array.isArray(value) ? value.map(label).join(', ') : label(value);
        }

        case 'relationship': {
            const known = labels[column.relationship] || {};
            return [].concat(value).map((id) => known[id]?.title ?? id).join(', ');
        }

        default:
            return Array.isArray(value) ? value.join(', ') : String(value);
    }
}

// ----- Dates ----------------------------------------------------------------
//
// Like the entry form's date picker: when a date field's format has a time
// (column.utc, Statamic 6's default even with the time hidden), the server sends
// and expects UTC ("2026-11-29T09:00:00.000Z"). The sheet shows and edits it as
// local text ("2026-11-29 10:00") in the field's time zone, or the browser's.

const ISO_UTC = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/;
const pad = (n) => String(n).padStart(2, '0');

function zoneOf(column) {
    return column.timezone && column.timezone !== 'auto' ? column.timezone : undefined;
}

/** The wall clock in a time zone (undefined: the browser's) at a moment. */
function wallClock(date, timeZone) {
    const parts = {};
    const format = new Intl.DateTimeFormat('en-US', {
        timeZone,
        hourCycle: 'h23',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
    for (const part of format.formatToParts(date)) parts[part.type] = part.value;
    return { y: +parts.year, mo: +parts.month, d: +parts.day, h: +parts.hour % 24, mi: +parts.minute, s: +parts.second };
}

/** "2026-11-29", "2026-11-29 9:05" or "2026-11-29 09:05:30" as numbers, or null when it is not a real date. */
function readDate(text) {
    const m = String(text).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/);
    if (!m) return null;
    const [y, mo, d] = [+m[1], +m[2], +m[3]];
    const h = m[4] === undefined ? undefined : +m[4];
    const mi = m[5] === undefined ? undefined : +m[5];
    const s = m[6] === undefined ? undefined : +m[6];
    const day = new Date(Date.UTC(y, mo - 1, d));
    if (day.getUTCFullYear() !== y || day.getUTCMonth() !== mo - 1 || day.getUTCDate() !== d) return null;
    if (h !== undefined && (h > 23 || mi > 59 || (s ?? 0) > 59)) return null;
    return { y, mo, d, h, mi, s };
}

function dateText(column, p) {
    let text = `${p.y}-${pad(p.mo)}-${pad(p.d)}`;
    if (column.time) text += ` ${pad(p.h ?? 0)}:${pad(p.mi ?? 0)}` + (column.seconds ? `:${pad(p.s ?? 0)}` : '');
    return text;
}

/** A value from the server as the sheet shows it. */
export function fromServer(column, value) {
    if (column.kind !== 'date' || !column.utc || typeof value !== 'string' || !ISO_UTC.test(value)) return value;
    return dateText(column, wallClock(new Date(value), zoneOf(column)));
}

/** A value from the sheet as the server expects it. */
export function toServer(column, value) {
    if (column.kind !== 'date' || !column.utc || typeof value !== 'string') return value;
    const p = readDate(value);
    if (!p) return value;
    const wall = Date.UTC(p.y, p.mo - 1, p.d, p.h ?? 0, p.mi ?? 0, p.s ?? 0);
    // The zone's offset at that moment, checked twice for daylight saving changes.
    const offset = (t) => {
        const c = wallClock(new Date(t), zoneOf(column));
        return Date.UTC(c.y, c.mo - 1, c.d, c.h, c.mi, c.s) - t;
    };
    let utc = wall - offset(wall);
    utc = wall - offset(utc);
    return new Date(utc).toISOString();
}

/** Plain text for copying and CSV: ids rather than titles, so it pastes back. */
export function toText(column, value) {
    if (isEmpty(value)) return '';
    if (column.kind === 'toggle') return value ? 'yes' : 'no';
    if (Array.isArray(value)) return value.join(', ');
    return String(value);
}
