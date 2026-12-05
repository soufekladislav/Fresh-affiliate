'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const src=fs.readFileSync('assets/js/share.js','utf8');
async function run(mode){
 let writes=[],selected=0,commands=0,handlers={};
 const value='https://example.test/produkt/?ref=abc123&fa_share=1';
 const input={value,focus(){},select(){selected++},setSelectionRange(){}};
 const status={textContent:''},help={hidden:true},button={disabled:false,addEventListener(type,fn){handlers[type]=fn}};
 const trigger={getAttribute(){return 'dlg'},addEventListener(){}};
 const body={appendChild(){},classList:{add(){},remove(){}}};
 const dlg={id:'dlg',parentElement:body,addEventListener(){},querySelector(s){return ({'[data-fa-tiktok]':button,'.fa-share-tiktok-help':help,'[data-fa-tiktok-status]':status,'.fa-share-url input':input})[s]||null}};
 const widget={dataset:{},querySelector(){return trigger}};
 const doc={body,readyState:'complete',querySelectorAll(s){return s==='.fa-share-backdrop'?[dlg]:s==='[data-fa-share-widget]'?[widget]:[]},getElementById(){return dlg},addEventListener(){},execCommand(cmd){assert.equal(cmd,'copy');commands++;return mode==='fallback'}};
 const clipboard={writeText:async text=>{if(mode!=='success')throw Error('denied');writes.push(text)}};
 vm.runInNewContext(src,{document:doc,navigator:{clipboard},window:{isSecureContext:true}});
 await handlers.click({currentTarget:button});
 assert.equal(help.hidden,false);assert.equal(button.disabled,false);
 if(mode==='success'){assert.deepEqual(writes,[value]);assert.match(status.textContent,/zkopírován/);assert.equal(commands,0);}
 else if(mode==='fallback'){assert.equal(commands,1);assert.match(status.textContent,/zkopírován/);}
 else{assert.ok(selected>0);assert.match(status.textContent,/ručně/);}
}
(async()=>{for(const mode of ['success','fallback','denied'])await run(mode);console.log('TikTok referral copy: all three cases passed');})().catch(err=>{console.error(err);process.exitCode=1;});
