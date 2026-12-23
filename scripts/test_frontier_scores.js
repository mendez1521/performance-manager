const fs=require('node:fs'),assert=require('node:assert/strict'),vm=require('node:vm');
const php=require('node:child_process').execFileSync;
const rows=php('C:/xampp/php/php.exe',['-r','require "includes/boot.php";echo deliverable_criteria_rows_html();'],{encoding:'utf8'});
assert.equal((rows.match(/data-score=/g)||[]).length,15);
const source=fs.readFileSync('deliverables.php','utf8');
const preview=source.slice(source.indexOf('function updateReviewPreview()'),source.indexOf('window.updateReviewPreview ='));
const evalPage=fs.readFileSync('evaluations.php','utf8');
const formula=evalPage.slice(evalPage.indexOf('function evalPreview()'),evalPage.indexOf('function evalScore('));
for(const lang of ['en','es','fr']){
 const els={evalScoreValue:{value:'90'},reviewFeedbackLabel:{dataset:{}}};
 const selects=[35,30,15].map(w=>({value:'',selectedIndex:0,options:[{getAttribute:()=> '70'}],selectedOptions:[{dataset:{score:'70'}}],closest:()=>({getAttribute:()=>String(w)})}));
 const ctx={document:{getElementById:id=>els[id]??={style:{}},querySelectorAll:()=>selects,querySelector:()=>null},window:{__currentAuto:{auto:80,weight:60},APP_LOCALE:lang},reviewDecision:()=> 'aprobar',updateLevelDescriptions(){}};
 vm.runInNewContext(formula+preview+'evalPreview();updateReviewPreview()',ctx);
 assert.equal(parseFloat(els.evalFinalValue.innerText),84);
 assert.equal(els.reviewScoreValue.textContent,'—');
 selects.forEach(s=>s.value='parcial');ctx.updateReviewPreview();
 assert.equal(els.reviewFeedback.required,true);
 assert.equal(parseFloat(els.reviewScoreValue.textContent),70);
 ctx.window.__currentAuto=null;ctx.evalPreview();assert.equal(els.evalFinalBox.style.display,'none');
 console.log(lang,'OK');
}
