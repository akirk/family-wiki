/** Run with node --test tests/related-view.mjs. No WordPress or database needed. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const window = {};
for (const path of ['lib/agentree/agentree.js', 'related-model.js', 'lib/agentree/fan.js', 'lib/donncha/horizontal.js']) {
 runInNewContext(readFileSync(new URL('../assets/' + path, import.meta.url), 'utf8'), { window });
}
const engine = window.FamilypediaKinship;
const person = (title, parents = [], relationships = [], sex = 'Unknown') => ({ title, parents, relationships, sex });

test('remarriages retain the actual parents and marriage-only connections', () => {
 const model = window.FamilypediaRelatedModel({
  1: person('Pat', [], [{id:2,wed:true},{id:3,wed:false}], 'Male'),
  2: person('First spouse', [], [{id:1,wed:true}]),
  3: person('Second partner', [], [{id:1,wed:false}]),
  4: person('Older child', [1,2]), 5: person('Younger child', [1,3]),
  6: person('Unconnected')
 });
 const get = id => model.byId.get(String(id));
 assert.deepEqual(Array.from(model.parentsOf(get(4)), n => n.id), ['1','2']);
 assert.deepEqual(Array.from(model.parentsOf(get(5)), n => n.id), ['1','3']);
 assert.equal(model.unwed(get(1), get(2)), false);
 assert.equal(model.unwed(get(1), get(3)), true);
 const path = engine.kinStretches(model, get(2), get(5));
 assert.deepEqual(Array.from(path, pair => Array.from(pair, n => n.id)), [['2','2'],['1','5']]);
 const layout = engine.kinLayout(model, path);
 assert.deepEqual(Array.from(layout.cards, card => card.n.id), ['2','1','5']);
 assert.equal(layout.weds.length, 1);
 assert.equal(engine.kinStretches(model, get(4), get(6)), null);
});

test('one recorded parent gives a real ancestral path without inventing another parent', () => {
 const model = window.FamilypediaRelatedModel({
  a: person('Child A', ['p']), b: person('Child B', ['p']), p: person('Known parent')
 });
 const a = model.byId.get('a'), b = model.byId.get('b');
 const layout = engine.kinLayout(model, engine.kinStretches(model, a, b));
 assert.deepEqual(Array.from(layout.cards, card => card.n.id), ['a','b','p']);
 assert.equal(model.parentsOf(a).length, 1);
 assert.equal(layout.weds.length, 0);
 const self = engine.kinLayout(model, engine.kinStretches(model, a, a));
 assert.deepEqual(Array.from(self.cards, card => card.n.id), ['a']);
});


test('uncle and aunt summaries identify the older relative in either selection order', () => {
 const model = window.FamilypediaRelatedModel({
  grandparent: person('Grandparent'), parent: person('Parent', ['grandparent']),
  uncle: person('Morgan', ['grandparent'], [], 'Male'),
  aunt: person('Jo', ['grandparent'], [], 'Female'),
  unknown: person('Sam', ['grandparent']), child: person('Robin', ['parent'])
 });
 const child = model.byId.get('child');
 for (const [id, key, name] of [
  ['uncle', 'uncle_sentence', 'Morgan'], ['aunt', 'aunt_sentence', 'Jo'],
  ['unknown', 'avuncular_sentence', 'Sam']
 ]) {
  const relative = model.byId.get(id);
  for (const [first, second] of [[relative, child], [child, relative]]) {
   const summary = window.FamilypediaRelatedSummary(model, first, second);
   assert.equal(summary.key, key);
   assert.deepEqual(Array.from(summary.values).slice(0, 2), [name, 'Robin']);
  }
 }
});


test('direct ancestors and descendants retain sex and generation depth in both directions', () => {
 for (const [distance, sex, ancestorKey, descendantKey, greats] of [
  [1, 'Male', 'father_sentence', 'son_sentence', -1],
  [2, 'Male', 'grandfather_sentence', 'grandson_sentence', 0],
  [2, 'Female', 'grandmother_sentence', 'granddaughter_sentence', 0],
  [2, 'Unknown', 'grandparent_sentence', 'grandchild_sentence', 0],
  [3, 'Male', 'great_grandfather_sentence', 'great_grandson_sentence', 1],
  [4, 'Female', 'great_great_grandmother_sentence', 'great_great_granddaughter_sentence', 2],
  [6, 'Unknown', 'numbered_great_grandparent_sentence', 'numbered_great_grandchild_sentence', 4]
 ]) {
  const people = { 0: person('Older', [], [], sex) };
  for (let i = 1; i <= distance; i++) people[i] = person(i === distance ? 'Younger' : 'Generation ' + i, [i - 1], [], sex);
  const model = window.FamilypediaRelatedModel(people);
  const older = model.byId.get('0'), younger = model.byId.get(String(distance));
  const forward = window.FamilypediaRelatedSummary(model, older, younger);
  const reverse = window.FamilypediaRelatedSummary(model, younger, older);
  assert.equal(forward.key, ancestorKey);
  assert.equal(reverse.key, descendantKey);
  assert.deepEqual(Array.from(forward.values), ['Older', 'Younger', greats]);
  assert.deepEqual(Array.from(reverse.values), ['Younger', 'Older', greats]);
 }
});


test('cousin summaries distinguish once, twice and more generations removed', () => {
 const model = window.FamilypediaRelatedModel({
  g: person('Shared grandparent'), p: person('First parent', ['g']), q: person('Second parent', ['g']),
  a: person('First cousin', ['p']), b: person('Other cousin', ['q']),
  c: person('Once removed', ['b']), d: person('Twice removed', ['c']), e: person('Three times removed', ['d'])
 });
 const first = model.byId.get('a');
 for (const [id, key, removed] of [
  ['b', 'cousin_sentence', 0], ['c', 'cousin_once_sentence', 1],
  ['d', 'cousin_twice_sentence', 2], ['e', 'cousin_removed_sentence', 3]
 ]) {
  const other = model.byId.get(id);
  for (const [a, b] of [[first, other], [other, first]]) {
   const summary = window.FamilypediaRelatedSummary(model, a, b);
   assert.equal(summary.key, key);
   assert.deepEqual(Array.from(summary.values).slice(2), [1, removed]);
  }
 }
});


test('fan chart keeps parent sides, missing wedges, dates and escaped names', () => {
 const model = window.FamilypediaRelatedModel({
  1: person('Child <&>', [3, 2]),
  2: person('Father', [], [], 'Male'),
  3: person('Mother', [4], [], 'Female'),
  4: person('Grandmother', [], [], 'Female')
 });
 model.byId.get('1').years = '1980–2020';
 const chart = window.FamilypediaFan.drawFan(model, model.byId.get('1'));
 assert.deepEqual(Array.from(chart.slots.filter(s => s.g === 1), s => s.n.id), ['2', '3']);
 assert.deepEqual(Array.from(chart.slots.filter(s => s.g === 2), s => s.n && s.n.id), [null, null, null, '4']);
 assert.match(chart.svg, /Child &lt;&amp;&gt;/);
 assert.match(chart.svg, /1980–2020/);
 assert.equal(chart.svg.includes('Child <&>'), false);
 assert.equal(/NaN|Infinity/.test(chart.svg), false);
});

test('fan chart stops cyclic ancestry and retains ancestors shared by different branches', () => {
 const model = window.FamilypediaRelatedModel({
  1: person('Root', [2,3]), 2: person('Left', [4]),
  3: person('Right', [4]), 4: person('Shared', [1])
 });
 const chart = window.FamilypediaFan.drawFan(model, model.byId.get('1'));
 assert.equal(chart.slots.filter(s => s.n && s.n.id === '4').length, 2);
 assert.equal(Math.max(...chart.slots.map(s => s.g)), 3);
 assert.equal(/NaN|Infinity/.test(chart.svg), false);
});


test('horizontal ancestors keep repeated ancestry in both branches and stop loops', () => {
 const p = (parents = [], children = []) => ({ parents, children, partners: [] });
 const people = { root: p(['father', 'mother']), father: p(['shared']), mother: p(['shared']), shared: p(['root']), sibling: p(['father']), unrelated: p() };
 people.father.children = ['root', 'sibling'];
 const chart = window.FamilypediaHorizontal.layout(people, 'root');
 assert.deepEqual(Array.from(chart.nodes, n => [n.id, n.x, n.y]), [
  ['shared', 328, 0], ['father', 164, 0], ['shared', 328, 78], ['mother', 164, 78], ['root', 0, 39]
 ]);
 assert.equal(chart.width, 452);
 assert.equal(chart.height, 146);
 assert.equal(window.FamilypediaHorizontal.connection(people, chart.nodes, 'sibling'), 'father');
 assert.equal(window.FamilypediaHorizontal.connection(people, chart.nodes, 'unrelated'), null);
});
