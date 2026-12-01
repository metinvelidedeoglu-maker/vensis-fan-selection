const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const root = path.join(__dirname, '..');
const read = name => fs.readFileSync(path.join(root, name), 'utf8');
const window = {};
const context = vm.createContext({window});
const run = name => vm.runInContext(read(name), context, {filename: name});
run('data/ventilation-catalog.js');
const extension = 'data/ventilation-mpc-ed-f400.js';
run(extension);
run(extension);
run('products/ventilation.js');
run('js/core/utils.js');
run('js/core/state.js');
const catalog = window.VensisCatalog;
const models = catalog.modelsForSeries('VORTICE-MPC-ED-F400');

test('MPC ED product identities, documents and dimension tables cover all 69 models', () => {
  assert.equal(models.length, 69);
  assert.equal(new Set(models.map(m => catalog.modelSlug(m))).size, 69);
  assert.equal(models.filter(m => m.model.includes('-WEG')).length, 32);
  for (const model of models) {
    assert.equal(model.pricing.listPrice, null);
    assert.equal(model.technical.fireRating, 'F400');
    assert.equal(Object.keys(model.dimensions.values).length, 6);
    for (const name of [model.media.image, model.media.dimensionImage, catalog.product(model.id).catalogue.pdf]) {
      assert.ok(fs.existsSync(path.join(root, name)), name);
    }
  }
});

test('all pitch and speed curves match the agent snapshot and published efficiency points', () => {
  const snapshot = JSON.parse(read('api/agent/catalog-v1.json'));
  const agent = new Map(snapshot.models.filter(m => m.series === 'MPC ED F400').map(m => [m.id, m]));
  assert.equal(agent.size, 819);
  const pages = new Set();
  let matched = 0;
  for (const m of models) {
    const perf = m.performance;
    assert.equal(perf.curves.length, new Set(perf.controls).size);
    for (const c of perf.curves) {
      pages.add(c.sourcePage);
      const apiRow = agent.get(m.id + '|control:' + c.control);
      assert.equal(apiRow.productKey, m.id);
      assert.deepEqual(apiRow.selectionPoints, JSON.parse(JSON.stringify(c.sourcePoints)));
      const op = perf.operatingPoints.find(p => p.control === c.control);
      assert.equal(op.inletSoundPower.octaveBandsDbA.length, 8);
      assert.equal(c.mechanicalPowerKwByAirflow.length, c.sourcePoints.length);
      const e = op.peakEfficiency;
      if (!e) continue;
      const i = c.sourcePoints.findIndex((point, j) => j > 0 && c.sourcePoints[j-1][1] <= e.airflowM3h && e.airflowM3h <= point[1]);
      // Four printed ERP flows round slightly below the first plotted point.
      if (i < 0) {
        const [p, q] = c.sourcePoints[0];
        assert.ok(Math.abs(q - e.airflowM3h) < 0.003 * e.airflowM3h);
        assert.ok(Math.abs(p - e.staticPressurePa) < 0.005 * e.staticPressurePa);
        continue;
      }
      const [p0, q0] = c.sourcePoints[i-1];
      const [p1, q1] = c.sourcePoints[i];
      const pressure = p0 + (p1-p0) * (e.airflowM3h-q0) / (q1-q0);
      assert.ok(Math.abs(pressure - e.staticPressurePa) < 0.005 * e.staticPressurePa, m.model + ' ' + c.control);
      matched++;
    }
  }
  assert.equal(pages.size, 101);
  assert.equal(matched, 233);
});

test('all 69 models have English and Turkish routes in the production sitemap', () => {
  const {execFileSync} = require('node:child_process');
  const xml = execFileSync('php', ['sitemap-fans.php'], {cwd: root, encoding: 'utf8', maxBuffer: 8*1024*1024});
  for (const model of models) {
    for (const lang of ['en', 'tr']) {
      const loc = '<loc>https://select.vensis.com.tr/' + lang + '/fan/vortice/mpc-ed-f400/' + catalog.modelSlug(model) + '/</loc>';
      assert.ok(xml.includes(loc), loc);
    }
  }
});
