const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'..');
require('../data/accessories-catalog.js');
const approved=[
  {
    "id": "fc51-220-075",
    "model": "FC-51 - 220V - 0,75kW Frekans İnverteri",
    "category": "Frekans İnverteri",
    "manufacturer": "VLT",
    "price": 500,
    "specs": "220 V • 0,75 kW",
    "sourcePage": ""
  },
  {
    "id": "fc51-220-150",
    "model": "FC-51 - 220V - 1,5kW Frekans İnverteri",
    "category": "Frekans İnverteri",
    "manufacturer": "VLT",
    "price": 600,
    "specs": "220 V • 1,5 kW",
    "sourcePage": ""
  }
];
const source=globalThis.VensisAccessoriesCatalog;
const php="require 'api/agent/catalog-fc51-220-addition.php'; $base=json_decode(stream_get_contents(STDIN),true,256,JSON_THROW_ON_ERROR); $next=agent_catalog_add_fc51_220($base); if ($next!==agent_catalog_add_fc51_220($next)) exit(1); echo json_encode($next,JSON_THROW_ON_ERROR);";
function overlay(base){return JSON.parse(execFileSync('php',['-r',php],{cwd:root,input:JSON.stringify(base),encoding:'utf8'}));}
test('approved FC-51 source rows, pricing, model names, image and order',()=>{
  assert.equal(source.currency,'EUR');
  for(const expected of approved){
    const rows=source.items.filter(x=>x.id===expected.id);
    assert.equal(rows.length,1);
    const {image,...row}=rows[0];
    assert.equal(image,'assets/accessories/danfoss-vlt-drive.jpg');
    assert.deepEqual(row,expected);
  }
  const start=source.items.findIndex(x=>x.id==='fc51-220-055');
  assert.ok(start>=0);
  assert.deepEqual(source.items.slice(start+1,start+3).map(x=>x.id),approved.map(x=>x.id));
});
test('PHP overlay matches source, preserves existing rows, and is idempotent',()=>{
  const before={id:'fc51-220-055',price:475};
  const after={id:'unrelated',price:20};
  const baseline={schemaVersion:1,sourceHash:'a'.repeat(64),models:[{id:'unchanged'}],accessories:{currency:'EUR',items:[before,after]}};
  const result=overlay(baseline);
  assert.deepEqual(result.models,baseline.models);
  assert.deepEqual(result.accessories.items,[before,...approved,after]);
  assert.match(result.sourceHash,/^[0-9a-f]{64}$/);
  assert.notEqual(result.sourceHash,baseline.sourceHash);
  assert.deepEqual(overlay(result),result);
  const partial={...baseline,accessories:{currency:'EUR',items:[before,approved[0],after]}};
  assert.deepEqual(overlay(partial).accessories.items,[before,...approved,after]);
  const domain=fs.readFileSync(path.join(root,'api/agent/domain.php'),'utf8');
  assert.match(domain,/catalog-fc51-220-addition\.php/);
  assert.match(domain,/agent_catalog_add_fc51_220\(\$catalog\)/);
});
