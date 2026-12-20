// The CR dimension renderer adds mechanical measurements to the browser
// catalogue only; agent selection entries have no dimension field. This
// regression enforces that all agent models and accessories remain identical.
// The sourceHash changes because products/ventilation.js is included in it.
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import fs from 'node:fs';

const committed=JSON.parse(execFileSync('git',['show','HEAD:api/agent/catalog-v1.json'],{encoding:'utf8',maxBuffer:12*1024*1024}));
const compiled=JSON.parse(fs.readFileSync('api/agent/catalog-v1.json','utf8'));
assert.equal(compiled.schemaVersion,committed.schemaVersion);
assert.deepEqual(compiled.models,committed.models,'CR dimension backfill must not change agent selection rows');
// The approved flexible duct is loaded by the live PHP catalogue overlay.
const duct = {id:'simflekstpvc-black-05',model:'SIMFLEKSTPVC BLACK 05 (0.5mm)',category:'Esnek Hava Kanalı',manufacturer:'',price:40,specs:'Birim: metre • 0,5 mm • Kelepçe dahil • Liste fiyatı: 40 EUR/m',sourcePage:''};
const expectedAccessories = committed.accessories.items.some(item=>item.id===duct.id) ? committed.accessories : {...committed.accessories,items:[...committed.accessories.items,duct]};
const approvedFC51 = [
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
const itemsWithFC51 = [...expectedAccessories.items];
let fc51Anchor = 'fc51-220-055';
for (const row of approvedFC51) {
  if (!itemsWithFC51.some(item=>item.id===row.id)) {
    const index = itemsWithFC51.findIndex(item=>item.id===fc51Anchor);
    itemsWithFC51.splice(index<0?itemsWithFC51.length:index+1,0,row);
  }
  fc51Anchor=row.id;
}
assert.deepEqual(compiled.accessories,{...expectedAccessories,items:itemsWithFC51},'Only approved duct and FC-51 accessories may be added.');
assert.match(compiled.sourceHash,/^[0-9a-f]{64}$/);
assert.notEqual(compiled.sourceHash,committed.sourceHash);
console.log('PASS: agent rows unchanged; approved duct catalogue addition verified.');
