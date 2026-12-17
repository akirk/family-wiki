/** Run with node --test tests/related-view.mjs. No WordPress or database needed. */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const window = {};
for (const path of ['lib/agentree/agentree.js', 'related-model.js']) {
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
