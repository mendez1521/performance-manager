/** Run only against a development DB with local role fixtures, in an isolated test browser. */
const {chromium}=require('playwright'),fs=require('node:fs'),{spawnSync}=require('node:child_process');
const js=fs.readFileSync('js/i18n.js','utf8');
const pages='dashboard tasks assigned-work mis-asignaciones performance-plan job-profile job-profiles notifications my-department reports objectives evaluations deliverables positions users employees performance-checkins performance-behaviors departments settings company-permissions permissions mi-nivel noticias noticias-admin roles team'.split(' ');
(async()=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try{
 const tab=await browser.newPage();
 let count=0,skipped=0,failed=0,html='';
 const errors=new Set(),missing=new Set();
 tab.on('pageerror',e=>errors.add(e.message));
 await tab.route('**/*',r=>r.request().isNavigationRequest()&&r.request().url()==='http://localhost/test' ?r.fulfill({contentType:'text/html; charset=utf-8',body:html}):r.abort());
 const labels=Object.values(JSON.parse(fs.readFileSync('includes/ui_catalog.json','utf8'))).filter(([es,en,fr])=>es!==en&&fr!==en&&en.length>4).map(r=>r[1]);
 for(const id of (process.env.PM_TEST_IDS || '2,14,17,12,15,1,413').split(',').map(Number)) {
 let tested=0;
 for(const page of pages){
 const php='$_SERVER["REQUEST_METHOD"]="GET"; $_SERVER["SCRIPT_NAME"]="/'+page+'.php";$_COOKIE["pm_language_v3"]="en"; require "includes/boot.php"; $_SESSION["user_id"]='+id+'; $GLOBALS["current_user"]=current_user(); include "'+page+'.php";';
 const result=spawnSync('C:/xampp/php/php.exe',['-r',php],{encoding:'utf8',maxBuffer:12000000});
 if(result.status || /Fatal error|Warning:/.test(result.stdout)) {console.log('PHP',page,id);failed++;continue}
 if(!result.stdout.includes('data-language-choice')){skipped++;continue}
 html=result.stdout.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi,'');
 await tab.goto('http://localhost/test');
 await tab.addScriptTag({content:js});
 try{
 const left=await tab.evaluate(async labels=>{
 const english=new Set(labels),left=[];
 for(const lang of ['fr','es','en']){
 document.querySelector('[data-language-choice="'+lang+'"]').click();
 await new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
 if(document.documentElement.lang!==lang || document.cookie.includes('pm_language_v3=')) throw Error(lang);
 for(const el of document.querySelectorAll('[data-pm-key]')) if(el.textContent!==window.pmText(el.dataset.pmKey,el.dataset)) throw Error('key '+el.dataset.pmKey);
 if(lang==='es')for(const el of document.querySelectorAll('button,th,label,summary,.sidebar-link,h1,h2,h3'))if(english.has(el.textContent.trim())) left.push(el.textContent.trim());
 }
 return left;
 },labels);
 left.forEach(v=>missing.add(page+' '+v));
 count++;tested++;
 }catch(e){failed++;console.log('FAIL',id,page,e.message)}
 }
 console.log('Fixture',id,tested);
 }
 console.log({count,skipped,failed},[...errors],[...missing].slice(0,30));
 if(failed||errors.size||missing.size)process.exitCode=1;
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
