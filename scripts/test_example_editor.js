const {chromium}=require('playwright'),fs=require('node:fs'),assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try{
 const p=await browser.newPage(),errors=[];
 p.on('pageerror',e=>errors.push(e.message));
 const ui=JSON.parse(fs.readFileSync('includes/ui_catalog.json','utf8'));
 const task=ui["ui.example_prepare_the_first_request_report"];
 const desc=ui["ui.collect_the_cases_handled_and_their_response_times"];
 const criteria=ui["ui.report_showing_case_counts_response_times_and_pending_a"];
 const obj=ui["ui.example_organize_weekly_request_follow_ups"];
 await p.setContent('<button data-language-choice=fr>FR</button><button data-language-choice=es>ES</button><button data-language-choice=en>EN</button><span class="badge badge-success">Convertida</span><form><input name=title id=editTitle><textarea name=description id=editDescription></textarea><textarea name=acceptance_criteria id=editAcceptance></textarea></form><form><input name=title id=objEditTitle></form>');
 await p.addScriptTag({path:'js/i18n.js'});
 await p.evaluate(([a,b,c,d])=>{
 editTitle.value=a;editDescription.value=b;editAcceptance.value=c;objEditTitle.value=d;
 pmLocalizeEditor('task');pmLocalizeEditor('objective');
 },[task[0],desc[0],criteria[0],obj[0]]);
 for(const [i,lang] of [[1,'en'],[2,'fr'],[0,'es'],[1,'en']]){
 await p.click('[data-language-choice='+lang+']');
 assert.equal(await p.inputValue('#editTitle'),task[i]);
 assert.equal(await p.inputValue('#editDescription'),desc[i]);
 assert.equal(await p.inputValue('#editAcceptance'),criteria[i]);
 assert.equal(await p.inputValue('#objEditTitle'),obj[i]);
 assert.equal(await p.textContent('.badge'),ui['status.converted'][i]);
 assert.equal(await p.evaluate(()=>new FormData(editTitle.form).get('title')),task[0]);
 }
 await p.fill('#editDescription','Custom text');
 await p.click('[data-language-choice=fr]');
 assert.equal(await p.evaluate(()=>new FormData(editTitle.form).get('description')),'Custom text');
 assert.deepEqual(errors,[]);
 console.log('ES EN FR examples, edits, badge and original payload OK');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});

