/* EGMS v5: Customer autocomplete without external dependencies. */
(() => {
  const conf = window.egmsCustomerLookup;
  if (!conf) return;
  document.querySelectorAll('form').forEach(form => {
    const field = form.querySelector('input[name="customer_name"],input[name="name"]');
    if (!field || !['egms_mobile_create_pkb','egms_save_pkb_quick','egms_save_customer'].includes(form.querySelector('input[name="action"]')?.value)) return;
    const input = form.querySelector('input[name="customer_id"]') || document.createElement('input');
    input.type = 'hidden'; input.name = 'customer_id';
    if (!input.parentNode) form.appendChild(input);
    const shop = form.querySelector('input[name="workshop_name"]');
    const wa = form.querySelector('input[name="whatsapp"]');
    const address = form.querySelector('textarea[name="address"]');
    const type = form.querySelector('select[name="customer_type"]');
    const wrap = document.createElement('div');wrap.className = 'egms-v5-customer-results';wrap.hidden = true;
    wrap.setAttribute('role','listbox');wrap.setAttribute('aria-label','Pelanggan yang sudah terdaftar');
    field.after(wrap);
    const hint = document.createElement('div');hint.className = 'egms-v5-customer-hint';
    hint.textContent = 'Ketik minimal 2 huruf untuk mencari customer yang sudah tersimpan.';wrap.after(hint);
    let timer = 0, serial = 0, picked = false;
    const clear = () => { if (picked) { input.value = ''; picked = false; hint.textContent = 'Pilihan dibatalkan. Cari customer lagi untuk menghindari duplikat.'; } };
    [field,shop,wa].filter(Boolean).forEach(el=>el.addEventListener('input',clear));
    const lookup = () => {
      const term = (field.value.trim().length >= 2 ? field.value.trim() : (shop?.value.trim() || ''));
      if (term.length < 2) { wrap.hidden=true;wrap.replaceChildren();return; }
      const my=++serial;
      const u = new URL(conf.url,window.location.origin);
      u.searchParams.set('action','egms_customer_lookup');u.searchParams.set('nonce',conf.nonce);u.searchParams.set('term',term);
      fetch(u.toString(),{credentials:'same-origin'}).then(r=>r.ok?r.json():Promise.reject()).then(json=>{
        if(my!==serial || !json.success)return;
        wrap.replaceChildren();const rows=json.data||[];
        if(!rows.length){wrap.hidden=true;hint.textContent = 'Belum ada yang cocok. Customer baru akan dibuat saat menyimpan PKB.';return;}
        rows.forEach(item=>{
          const button=document.createElement('button');button.type='button';button.className='egms-v5-customer-choice';button.setAttribute('role','option');
          const name=document.createElement('strong');name.textContent=(item.workshop_name?item.workshop_name+' · ':'')+item.name;
          const meta=document.createElement('small');meta.textContent=item.code+' · '+(item.whatsapp||'WA belum ada')+' · '+item.pkb_count+' PKB';
          button.append(name,meta);
          button.addEventListener('click',()=>{
            input.value=String(item.id);picked=true;field.value=item.name;
            if(shop)shop.value=item.workshop_name||'';
            if(wa)wa.value=item.whatsapp||'';
            if(address)address.value=item.address||'';
            if(type){const option=[...type.options].find(o=>o.value===item.customer_type||(item.customer_type==='bengkel_rekanan'&&o.value==='bengkel'));if(option)type.value=option.value;}
            wrap.hidden=true;hint.textContent='✓ Menggunakan customer lama: '+(item.workshop_name||item.name)+' ('+item.code+')';
          });wrap.appendChild(button);
        });wrap.hidden=false;hint.textContent='Customer ditemukan. Tekan nama untuk menggunakan data yang sudah ada.';
      }).catch(()=>{if(my===serial){wrap.hidden=true;hint.textContent='Pencarian gagal; periksa jaringan sebelum menyimpan.';}});
    };
    [field,shop,wa].filter(Boolean).forEach(el=>el.addEventListener('input',()=>{clearTimeout(timer);timer=setTimeout(lookup,230);}));
  });
})();
