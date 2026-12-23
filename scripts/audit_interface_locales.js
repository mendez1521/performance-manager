// Static UI audit. Dynamic database content needs an in-browser review.
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const root = path.resolve(__dirname, '..');
const source = fs.readFileSync(path.join(root, 'js/i18n.js'), 'utf8');
function translator(language) {
  const context = { window: { APP_LOCALE: language, confirm: () => true, alert: () => {} },
    document: { readyState: 'loading', addEventListener: () => {}, documentElement: {} },
    MutationObserver: class { observe() {} }, console };
  vm.createContext(context);
  vm.runInContext(source, context);
  return context.window.pmTranslate;
}
const translate = { en: translator('en'), fr: translator('fr') };
const files = [root, path.join(root, 'partials')].flatMap(dir =>
  fs.readdirSync(dir).filter(name => name.endsWith('.php')).map(name => path.join(dir, name)));
const spanish = /[¿¡áéíóúñ] |\b(?:de|del|la|el|para|por|sin|con|una|un|tarea|objetivo|empleado|entrega|reporte|departamento|perfil|evaluación|puesto)\b/i;
const rows = [];
for (const file of files) {
  const input = fs.readFileSync(file, 'utf8');
  const clean = input.replace(/<\?(?:php|=)[\s\S]*?\?>/g, '')
    .replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi, '');
  for (const match of clean.matchAll(/>([^<>]+)</g)) {
    const value = match[1].replace(/&nbsp;/g, ' ').replace(/&quot;/g, '"').replace(/\s+/g, ' ').trim();
    if (value.length < 9 || value.length > 180 || !spanish.test(value) || /[{}$]/.test(value)) continue;
    const missing = Object.keys(translate).filter(language => translate[language](value) === value);
    if (missing.length) rows.push({ file: path.relative(root, file).replace(/\\/g, '/'), value, missing });
  }
}
const unique = [...new Map(rows.map(row => [row.file + '\0' + row.value, row])).values()];
for (const row of unique) console.log(`${row.missing.join(',')}\t${row.file}\t${row.value}`);
console.error(`${unique.length} static UI strings need review`);
