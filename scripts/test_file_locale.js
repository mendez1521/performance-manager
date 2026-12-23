const {chromium}=require('playwright'),fs=require('node:fs'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try{
 const page=await browser.newPage({locale:'es-DO',viewport:{width:360,height:740}});
 const errors=[];
 page.on('pageerror',e=>errors.push(e.message));
 const inputs=fs.readdirSync('.').filter(f=>f.endsWith('.php')).flatMap(f=>fs.readFileSync(f,'utf8').match(/<input\b[^>]*type="file"[^>]*>/g)||[]);
 await page.setContent('<meta charset=utf-8><form><button type=button data-language-choice=en>EN</button><button type=button data-language-choice=fr>FR</button><button type=button data-language-choice=es>ES</button>'+inputs.join('')+'<button type=reset>Reset</button></form>');
 await page.addStyleTag({path:'css/style.css'});
 await page.addScriptTag({path:'js/i18n.js'});
 const box=page.locator('.pm-file-picker');
 assert.equal(await box.count(),10);
 const logo=page.locator('#company-logo');
 for(const [lang,label,empty] of [['en','Choose file','No file chosen'],['es','Seleccionar archivo','Sin archivos seleccionados'],['fr','Choisir un fichier','Aucun fichier sélectionné'],['en','Choose file','No file chosen']]){
   await page.locator('[data-language-choice='+lang+']').click();
   assert.equal(await page.locator('.pm-file-action').getByText(label,{exact:true}).count() || (await page.locator('.pm-file-action').allTextContents()).filter(t=>t===label).length,10);
   assert.ok((await page.locator('.pm-file-caption').allTextContents()).every(t=>t===empty));
 }
 const chosen=page.waitForEvent('filechooser',{timeout:3000});
 await logo.click();
 await (await chosen).setFiles({name:'Archivo de prueba.png',mimeType:'image/png',buffer:Buffer.from('test')});
 await page.locator('[data-language-choice=fr]').click();
 assert.equal(await logo.evaluate(el=>new FormData(el.form).get('company_logo').name),'Archivo de prueba.png');
 assert.equal(await page.locator('.has-files .pm-file-caption').textContent(),'Archivo de prueba.png');
 await page.locator('[type=reset]').click();
 await page.waitForFunction(()=>!document.querySelector('.has-files'));
 assert.ok(await box.evaluateAll(items=>items.every(el=>el.scrollWidth<=el.clientWidth+1)));
 assert.deepEqual(errors,[]);
 console.log(inputs.length,'inputs, 10 visible, EN ES FR, choose + submit payload + reset OK');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
