(()=>{'use strict';
const all=(s,root=document)=>Array.from(root.querySelectorAll(s));
const close=(dlg)=>{if(!dlg)return;dlg.hidden=true;document.body.classList.remove('fa-share-open');const id=dlg.id;const trigger=document.querySelector('[aria-controls="'+id+'"]');if(trigger)trigger.focus({preventScroll:true});};
const init=()=>{
 // A fixed overlay must live in <body>, outside Elementor's backdrop-filtered header.
 all('.fa-share-backdrop').forEach(dlg=>{if(dlg.parentElement!==document.body)document.body.appendChild(dlg);});
 all('[data-fa-share-widget]').forEach(w=>{
  if(w.dataset.faReady)return;w.dataset.faReady='1';
  const trigger=w.querySelector('.fa-share-trigger');const dlg=document.getElementById(trigger?.getAttribute('aria-controls'));
  if(!trigger||!dlg)return;
  trigger.addEventListener('click',()=>{all('.fa-share-backdrop').forEach(el=>{el.hidden=true;});dlg.hidden=false;document.body.classList.add('fa-share-open');dlg.querySelector('.fa-share-close')?.focus();});
  dlg.querySelector('.fa-share-close')?.addEventListener('click',()=>close(dlg));
  dlg.addEventListener('click',e=>{if(e.target===dlg)close(dlg);});
  dlg.querySelector('[data-fa-copy]')?.addEventListener('click',async e=>{
    const el=dlg.querySelector('.fa-share-url input');if(!el)return;
    try{if(navigator.clipboard&&window.isSecureContext)await navigator.clipboard.writeText(el.value);else{el.focus();el.select();document.execCommand('copy');}e.currentTarget.textContent='Zkopírováno';}
    catch(_){el.select();e.currentTarget.textContent='Označeno – zkopíruj';}
  });
  const form=dlg.querySelector('[data-fa-share-wall]');if(form)form.addEventListener('submit',async e=>{
    e.preventDefault();const btn=form.querySelector('button[type=submit]'),status=form.querySelector('.fa-share-status');
    if(!btn||!status)return;btn.disabled=true;status.textContent='Publikuji na zdi…';
    try{
      const fd=new FormData(form);
      const response=await fetch(form.dataset.faAjax||'/wp-admin/admin-ajax.php',{method:'POST',body:fd,credentials:'same-origin',headers:{'Accept':'application/json'}});
      const data=await response.json();
      if(!response.ok||!data.success)throw Error(data?.data?.message||'Příspěvek se nepodařilo publikovat.');
      status.textContent='Příspěvek je na zdi. ';
      if(data?.data?.url){const a=document.createElement('a');a.href=data.data.url;a.textContent='Otevřít příspěvek';status.appendChild(a);}
    }catch(err){status.textContent=err.message||'Zkus to znovu.';}
    finally{btn.disabled=false;}
  });
 });
};
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
document.addEventListener('keydown',e=>{if(e.key==='Escape')all('.fa-share-backdrop:not([hidden])').forEach(close);});
})();
