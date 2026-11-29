// node tests/js/chunks.test.mjs — checks lib/chunks.js
import { inChunks } from '../../resources/js/lib/chunks.js';

let failures = 0;
const check = (ok, label) => { console.log((ok ? 'OK   ' : 'FEL  ') + label); if (!ok) failures++; };

const items = Array.from({ length: 250 }, (_, i) => i);
const sizes = [];
const seen = [];
let result = await inChunks(items, 100, async (chunk) => { sizes.push(chunk.length); return chunk; }, (answer, done) => seen.push([answer.length, done]));
check(JSON.stringify(sizes) === '[100,100,50]', 'Delas i 100 + 100 + 50');
check(JSON.stringify(seen) === '[[100,100],[100,200],[50,250]]', 'Varje svar rapporteras med hur många som är klara');
check(result.done === 250 && result.error === null, 'Allt klart utan fel');

const calls = [];
result = await inChunks(items, 100, async (chunk) => { calls.push(chunk[0]); if (chunk[0] === 100) throw new Error('timeout'); return chunk; }, () => {});
check(JSON.stringify(calls) === '[0,100]', 'Slutar vid första felet och skickar inget mer');
check(result.done === 100 && result.error?.message === 'timeout', 'Säger hur många som hann sparas och vilket felet var');

const order = [];
await inChunks([1, 2, 3, 4], 2, (chunk) => new Promise((r) => setTimeout(() => { order.push('svar ' + chunk[0]); r(chunk); }, chunk[0] === 1 ? 30 : 0)), () => order.push('rapport'));
check(order.join(',') === 'svar 1,rapport,svar 3,rapport', 'En del i taget, i ordning');

result = await inChunks([], 100, async () => { throw new Error('ska inte anropas'); }, () => {});
check(result.done === 0 && result.error === null, 'Tom lista skickar ingenting');

process.exit(failures ? 1 : 0);
