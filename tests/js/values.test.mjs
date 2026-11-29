// TZ=Europe/Stockholm node tests/js/values.test.mjs — date conversions in lib/values.js
globalThis.__ = (s, r = {}) => s.replace(/:(\w+)/g, (_, k) => r[k] ?? _);
const { fromServer, toServer, parse } = await import('../../resources/js/lib/values.js');
const col = (extra) => ({ kind: 'date', utc: true, time: true, timezone: 'auto', ...extra });
const checks = [];
const eq = (label, a, b) => checks.push([label, a === b, a, b]);
eq('ISO -> local (TZ env)', fromServer(col(), '2026-11-29T09:00:00.000Z'), '2026-11-29 10:00');
eq('local -> ISO', toServer(col(), '2026-11-29 10:00'), '2026-11-29T09:00:00.000Z');
eq('summer time', toServer(col(), '2026-07-01 10:00'), '2026-07-01T08:00:00.000Z');
eq('explicit zone NY', fromServer(col({ timezone: 'America/New_York' }), '2026-11-29T15:00:00.000Z'), '2026-11-29 10:00');
eq('explicit zone NY back', toServer(col({ timezone: 'America/New_York' }), '2026-11-29 10:00'), '2026-11-29T15:00:00.000Z');
eq('date only, utc', fromServer(col({ time: false }), '2026-11-28T23:00:00.000Z'), '2026-11-29');
eq('date only back', toServer(col({ time: false }), '2026-11-29'), '2026-11-28T23:00:00.000Z');
eq('seconds', fromServer(col({ seconds: true }), '2026-11-29T09:00:05.000Z'), '2026-11-29 10:00:05');
eq('parse pads hour', parse(col(), '2026-11-29 9:05').value, '2026-11-29 09:05');
eq('parse adds midnight', parse(col(), '2026-11-29').value, '2026-11-29 00:00');
eq('parse ISO input', parse(col(), '2026-11-29T09:00:00.000Z').value, '2026-11-29 10:00');
eq('parse rejects 30 Feb', !!parse(col(), '2026-02-30 10:00').error, true);
eq('parse rejects time on date-only', !!parse(col({ time: false }), '2026-11-29 10:00').error, true);
eq('non-utc plain date untouched', toServer({ kind: 'date', utc: false }, '2026-11-29'), '2026-11-29');
let bad = 0;
for (const [label, ok, a, b] of checks) { if (!ok) bad++; console.log((ok ? 'OK  ' : 'FEL ') + label + (ok ? '' : `  got ${a} want ${b}`)); }
process.exit(bad ? 1 : 0);
