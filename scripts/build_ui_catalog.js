const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname,'..');
const catalog = fs.readFileSync(path.join(root,'includes/ui_catalog.json'),'utf8').trim();
const seen = new Set();
for (const [key,row] of Object.entries(JSON.parse(catalog))) {
  if (!Array.isArray(row) || row.length !== 3 || row.some(s => typeof s !== 'string' || !s.trim() || /[▁�]/.test(s)) || seen.has(row[0])) throw Error(key);
  const signature = s => JSON.stringify((s.match(/\{\w+\}/g)||[]).sort());
  if (row.some(s=>signature(s)!==signature(row[0]))) throw Error(key+' placeholders');
  seen.add(row[0]);
}
const file=path.join(root,'js/i18n.js');
const js=fs.readFileSync(file,'utf8');
const marker=/\/\* CATALOG_START \*\/[\s\S]*?\/\* CATALOG_END \*\//;
if (!marker.test(js)) throw Error('Missing catalog boundaries');
const next=js.replace(marker,()=> '/* CATALOG_START */'+catalog+'/* CATALOG_END */');
if (process.argv.includes('--check')) {
  if (js!==next) throw Error('Run node scripts/build_ui_catalog.js');
} else fs.writeFileSync(file,next);
console.log(seen.size,'ES/EN/FR');
