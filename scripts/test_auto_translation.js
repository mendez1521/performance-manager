// Isolated browser, simulated network with a delayed response and no browser translator.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const php = process.env.PHP_BIN || 'C:/xampp/php/php.exe';
for (const [saved, guest, expected] of [['fr','es','fr'],['fr','','fr'],['en','fr','en'],['','es','en']]) {
  const code = 'function get_setting($k){return "'+saved+'";} $_SESSION["user_id"]=10; $_COOKIE["pm_language_v3"]="'+guest+'";require "includes/i18n.php";echo app_locale();';
  assert.equal(execFileSync(php,['-r',code]).toString(),expected);
}
(async()=>{
  const browser = await chromium.launch({channel:'msedge',headless:true});
  try {
    const page = await browser.newPage({locale:'es-DO'});
    const calls=[], saves=[], errors=[];
    page.on('pageerror',e=>errors.push(e.message));
    await page.route('http://localhost/**', async r=>{
      const req=r.request(), params=new URLSearchParams(req.postData()||'');
      if(req.url().endsWith('language.php')){
        saves.push(params.get('locale'));
        return r.fulfill({json:{ok:true}});
      }
      if(req.url().endsWith('translate-work.php')){
        const target=params.get('target'), texts=params.getAll('texts[]');
        calls.push([target,texts]);
        if(target==='en') await new Promise(resolve=>setTimeout(resolve,250));
        return r.fulfill({json:{texts:texts.map(s=>target+' '+s)}});
      }
      return r.fulfill({contentType:'text/html',body:'<body class="app-body"><button data-language-choice="fr">FR</button><button data-language-choice="es">ES</button><button data-language-choice="en">EN</button><p data-work-text>Consolidar facturas trimestrales</p><p data-work-text>Consolidar facturas trimestrales</p><input value="Never send"><b translate="no" data-work-text>Private name</b></body>'});
    });
    await page.goto('http://localhost/test');
    await page.evaluate(()=>{window.APP_LOCALE='en';window.CSRF_TOKEN='test';document.cookie='pm_language_v3=es';});
    await page.addScriptTag({path:'js/i18n.js'});
    await page.click('[data-language-choice=fr]');
    await page.waitForFunction(()=>document.querySelector('p').textContent.startsWith('fr '));
    assert.equal(await page.evaluate(()=>document.cookie),'pm_language_v3=es');
    await page.click('[data-language-choice=es]');
    await page.waitForFunction(()=>document.querySelector('p').textContent.startsWith('es '));
    await page.click('[data-language-choice=en]');
    await page.waitForFunction(()=>document.querySelector('p').textContent.startsWith('en '));
    assert.deepEqual(calls.map(c=>c[0]),['en','fr','es']);
    for (const [,texts] of calls) assert.deepEqual(texts,['Consolidar facturas trimestrales']);
    assert.deepEqual(saves,['fr','es','en']);
    assert.deepEqual(errors,[]);
    console.log('Account, devices, delayed responses, caching, protected fields OK');
  } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
