/* EGMS 5.7.1: polling in-app decisions (not OS push or WhatsApp messages). */
(function(){
  'use strict';
  const root = document.querySelector('[data-egms-approval-alert]');
  if(!root || root.dataset.egmsLiveReady === '1') return;
  root.dataset.egmsLiveReady = '1';
  const list = root.querySelector('[data-egms-approval-items]');
  const heading = root.querySelector('[data-egms-alert-heading]');
  const caseLabel = document.querySelector('[data-egms-case-approval-indicator]');
  const panel = document.querySelector('[data-egms-approval-panel]');
  const refreshButton = panel?.querySelector('[data-egms-approval-refresh]');
  const refreshFeedback = panel?.querySelector('[data-egms-approval-refresh-feedback]');
  const csrf = root.dataset.egmsApprovalNonce;
  const url = root.dataset.egmsApprovalAjax;
  const caseId = root.dataset.egmsApprovalCase || '0';
  let seen = new Set(Array.from(list?.querySelectorAll('[data-egms-approval-id]')||[]).map(a=>String(a.dataset.egmsApprovalId)));
  let firstRequest = true;
  let running = false;
  let previousStatus = caseLabel ? caseLabel.dataset.egmsCaseApprovalStatus : null;
  const alertBox = document.createElement('div');
  alertBox.className = 'egms-estimate-live-toast';
  alertBox.setAttribute('role','status');
  alertBox.setAttribute('aria-live','polite');
  alertBox.hidden = true;
  root.parentNode.insertBefore(alertBox,root.nextSibling);
  function toast(message){
    alertBox.textContent = message;
    alertBox.hidden = false;
  }
  function updatePanel(c){
    if(!panel || !c) return;
    const requestId=Number(panel.dataset.egmsApprovalRequestId||0);
    if(requestId && c.request_id!==requestId){
      if(refreshFeedback) refreshFeedback.textContent = `Ada pengajuan lebih baru #${c.request_id}. Muat ulang halaman PKB untuk melihat link terbaru.`;
      return;
    }
    const status = panel.querySelector('[data-egms-request-status]');
    if(status && c.request_label) status.textContent=c.request_label;
    if(c.request_status && c.request_status!=='pending'){
      const cancelForm=panel.querySelector('[data-egms-cancel-pending]');
      const pendingWarning=panel.querySelector('[data-egms-pending-warning]');
      if(cancelForm) cancelForm.hidden=true;
      if(pendingWarning) pendingWarning.hidden=true;
    }
    const answer = panel.querySelector('[data-egms-request-answer]');
    const answerText = panel.querySelector('[data-egms-request-answer-text]');
    if(answer && answerText){
      if(c.responded_at){
        answerText.textContent=`${c.respondent || '-'} · ${c.responded_at}`;
        answer.hidden=false;
      }else{
        answer.hidden=true;
      }
    }
    const ul=panel.querySelector('[data-egms-approval-history]');
    if(ul && Array.isArray(c.history)){
      const fragment=document.createDocumentFragment();
      for(const entry of c.history){
        if(!Number.isInteger(entry.id)) continue;
        const li=document.createElement('li');
        const b=document.createElement('b');
        b.textContent=`#${entry.id} — ${entry.label}`;
        const small=document.createElement('small');
        small.textContent=[entry.date,entry.respondent].filter(Boolean).join(' · ');
        li.append(b,small);fragment.appendChild(li);
      }
      ul.replaceChildren(fragment);
    }
  }
  function draw(items){
    if(!list || !heading) return;
    const frag=document.createDocumentFragment();
    for(const item of items){
      if(!Number.isInteger(item.id) || !Number.isInteger(item.case_id)) continue;
      const a = document.createElement('a');
      a.href = item.url;
      a.dataset.egmsApprovalId=String(item.id);
      const b = document.createElement('b');
      b.textContent = `${item.case_code} — ${item.status_label}`;
      const small = document.createElement('small');
      small.textContent = `${item.respondent} · ${item.date}`;
      a.append(b,small); frag.append(a);
    }
    list.replaceChildren(frag);
    root.hidden=items.length===0;
    heading.textContent = `${items.length} keputusan estimasi terbaru`;
  }
  async function refresh(manual=false){
    if(running || (document.hidden && !manual)) return;
    if(manual && refreshFeedback) refreshFeedback.textContent='Memeriksa status dari server…';
    running=true;
    try{
      const args = new URLSearchParams({action:'egms_estimate_live',nonce:csrf,case_id:caseId});
      const res = await fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:args.toString()});
      if(!res.ok) {
        if(manual && refreshFeedback) refreshFeedback.textContent='Gagal mengambil status (HTTP '+res.status+'). Periksa koneksi dan login.';
        return;
      }
      const result=await res.json();
      if(!result?.success || !result.data){
        if(manual && refreshFeedback) refreshFeedback.textContent='Server tidak mengirim status. Coba muat ulang atau periksa login.';
        return;
      }
      const items=Array.isArray(result.data.recent)?result.data.recent:[];
      const fresh=items.filter(i=>!seen.has(String(i.id)));
      if(fresh.length && !firstRequest) toast('🔔 Keputusan estimasi baru diterima. Buka notifikasi untuk melihat PKB.');
      for(const item of items) seen.add(String(item.id));
      draw(items);
      const c=result.data.case;
      if(c && c.id === Number(caseId)){
        updatePanel(c);
        if(manual && refreshFeedback && (!panel || Number(panel.dataset.egmsApprovalRequestId||0) === c.request_id))
          refreshFeedback.textContent=`Status server: ${c.request_label || c.label} (pengajuan #${c.request_id}).`;
      }
      if(caseLabel && c && c.id === Number(caseId)){
        const label=caseLabel.querySelector('[data-egms-approval-label]');
        if(label) label.textContent=c.label;
        caseLabel.dataset.egmsCaseApprovalStatus=c.status;
        if(previousStatus && c.status!==previousStatus && !firstRequest)
          toast('🔔 Status persetujuan estimasi berubah: '+c.label+'.');
        previousStatus=c.status;
      }
      firstRequest=false;
    }catch(e){
      if(manual && refreshFeedback) refreshFeedback.textContent='Gagal tersambung ke server. Periksa koneksi internet.';
    }
    finally{running=false;}
  }
  if(refreshButton) refreshButton.addEventListener('click',()=>refresh(true));
  refresh();
  const timer=window.setInterval(()=>refresh(false),25000);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden) refresh();});
  window.addEventListener('pagehide',()=>window.clearInterval(timer),{once:true});
})();
