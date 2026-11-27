let deferredPrompt;
window.addEventListener('beforeinstallprompt',e=>{e.preventDefault();deferredPrompt=e;const b=document.getElementById('egmsInstall');if(b)b.hidden=false});
document.addEventListener('click',async e=>{if(e.target.id==='egmsInstall'&&deferredPrompt){deferredPrompt.prompt();await deferredPrompt.userChoice;deferredPrompt=null;e.target.hidden=true}});
if('serviceWorker'in navigator){window.addEventListener('load',()=>navigator.serviceWorker.register('/egms-mobile-sw.js').catch(()=>{}));}

(()=>{
    const viewer=document.getElementById('egmsPhotoViewer');
    const image=document.getElementById('egmsPhotoViewerImage');
    const title=document.getElementById('egmsPhotoViewerTitle');
    const caption=document.getElementById('egmsPhotoViewerCaption');
    const back=document.getElementById('egmsPhotoBack');
    if(!viewer||!image||!back)return;

    let open=false;

    const hideViewer=()=>{
        if(!open)return;
        open=false;
        viewer.hidden=true;
        viewer.setAttribute('aria-hidden','true');
        document.body.classList.remove('egmsm-photo-viewer-open');
        image.removeAttribute('src');
        image.alt='';
        caption.textContent='';
        caption.hidden=true;
    };

    const closeViewer=()=>{
        if(!open)return;
        if(history.state&&history.state.egmsPhotoViewer){
            history.back();
        }else{
            hideViewer();
        }
    };

    document.addEventListener('click',e=>{
        const trigger=e.target.closest('.egmsm-photo-view');
        if(!trigger)return;
        e.preventDefault();
        const url=trigger.dataset.photoUrl||'';
        if(!url)return;
        const photoTitle=trigger.dataset.photoTitle||'Foto Dokumentasi';
        const photoCaption=trigger.dataset.photoCaption||'';
        image.src=url;
        image.alt=photoTitle;
        title.textContent=photoTitle;
        caption.textContent=photoCaption;
        caption.hidden=!photoCaption;
        viewer.hidden=false;
        viewer.setAttribute('aria-hidden','false');
        document.body.classList.add('egmsm-photo-viewer-open');
        open=true;
        history.pushState({egmsPhotoViewer:true},document.title,window.location.href);
    });

    back.addEventListener('click',closeViewer);
    window.addEventListener('popstate',()=>{if(open)hideViewer();});
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&open)closeViewer();});
})();


// Bagikan / salin tautan nota online.
document.addEventListener('click',async e=>{
    const share=e.target.closest('[data-egms-share-url]');
    if(share){
        e.preventDefault();
        const url=share.dataset.egmsShareUrl||'';
        const title=share.dataset.egmsShareTitle||'Nota EGMS';
        if(!url)return;
        try{
            if(navigator.share){
                await navigator.share({title,text:title,url});
            }else if(navigator.clipboard){
                await navigator.clipboard.writeText(url);
                alert('Link nota berhasil disalin.');
            }
        }catch(err){}
        return;
    }
    const copy=e.target.closest('[data-egms-copy-url]');
    if(copy){
        e.preventDefault();
        const url=copy.dataset.egmsCopyUrl||'';
        if(!url)return;
        try{
            if(navigator.clipboard){
                await navigator.clipboard.writeText(url);
                alert('Link nota berhasil disalin.');
            }else{
                window.prompt('Salin link nota berikut:',url);
            }
        }catch(err){window.prompt('Salin link nota berikut:',url);}
    }
});

// v4.8: Detail PKB friendly — accordion informatif + aksi cepat.
// Satu panel utama dibuka pada satu waktu agar halaman tetap pendek di layar HP.
(()=>{
    const ready=(fn)=>{
        if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',fn,{once:true});
        else fn();
    };

    ready(()=>{
        const main=document.querySelector('.egmsm-main.egmsm-case-detail');
        if(!main||!main.querySelector('.egmsm-case-hero')) return;

        // v5.9.9: urutkan panel Detail PKB mengikuti alur kerja admin.
        // Hanya memindahkan node DOM yang sudah ada; formulir, nonce, dan fungsi simpan tidak diubah.
        const panelOrder = [
            '#egms-section-info',
            '#egms-section-photo-upload',
            '#egms-sparepart',
            '#egms-section-estimate',
            '#egms-customer-tracking',
            '#egms-estimate-approval',
            '#egms-section-progress',
            '#egms-wa-notification',
            '#egms-service-report',
            '#egms-qr-pkb',
            '#egms-warranty-return',
            '#egms-photo-edit',
            '#egms-photo-gallery',
            '#egms-dp',
            '#egms-kasir'
        ];
        // Gunakan riwayat aktivitas sebagai batas; panel lain yang tidak dikenal tetap utuh.
        const lastAnchor=main.querySelector(':scope > #egms-section-activity') ||
                         main.querySelector(':scope > #egms-section-delete');
        if(lastAnchor){
            panelOrder.forEach(selector=>{
                const node=main.querySelector(':scope > '+selector);
                if(node) main.insertBefore(node,lastAnchor);
            });
        }

        // v5.10.0: tampilkan dua sumber biaya dalam SATU accordion.
        // Panel formulir/nonce lama tetap dipertahankan, hanya digabung tampilan.
        const costPanel=main.querySelector(':scope > #egms-sparepart');
        const servicePanel=main.querySelector(':scope > #egms-section-estimate');
        if(costPanel && servicePanel){
            servicePanel.classList.add('egmsm-biaya-embedded');
            costPanel.appendChild(servicePanel);
        }

        const params=new URLSearchParams(window.location.search);
        const caseId=params.get('case_id')||main.querySelector('.egmsm-case-kicker span')?.textContent?.trim()||'case';
        const storageKey=`egmsAccordionV48:${caseId}`;
        let saved=[];
        try{
            const parsed=JSON.parse(sessionStorage.getItem(storageKey)||'[]');
            if(Array.isArray(parsed)) saved=parsed;
        }catch(err){ saved=[]; }

        const slugify=(value)=>String(value||'panel')
            .toLowerCase()
            .normalize('NFD').replace(/[\u0300-\u036f]/g,'')
            .replace(/[^a-z0-9]+/g,'-')
            .replace(/^-+|-+$/g,'')||'panel';

        const normalize=(value)=>String(value||'').replace(/\s+/g,' ').trim().toLowerCase();
        const metaFor=(title)=>{
            const t=normalize(title);
            if(t.includes('informasi pekerjaan')) return {icon:'🧾',desc:'Customer, kendaraan, teknisi, modul, dan keluhan'};
            if(t.includes('update laporan')) return {icon:'📝',desc:'Ubah status dan tulis progres pekerjaan'};
            if(t.includes('kirim foto')) return {icon:'📷',desc:'Ambil atau unggah dokumentasi terbaru'};
            if(t.includes('foto dokumentasi')) return {icon:'🖼️',desc:'Lihat, edit, dan kelola foto pekerjaan'};
            if(t.includes('biaya pekerjaan')) return {icon:'💰',desc:'Jasa, sparepart, estimasi, dan biaya tambahan dalam satu panel'};
            if(t.includes('penggunaan sparepart')) return {icon:'🔧',desc:'Stok inventory dan part di luar stok'};
            if(t.includes('estimasi biaya')) return {icon:'💰',desc:'Rincian rencana biaya perbaikan customer'};
            if(t.includes('kasir')) return {icon:'💳',desc:'Tagihan, pembayaran, dan nota online'};
            if(t.includes('uang dp')) return {icon:'💰',desc:'DP customer dan sisa beban akhir'};
            if(t.includes('qr pkb')) return {icon:'▦',desc:'Mode view customer, riwayat, dan masa garansi'};
            if(t.includes('klaim garansi')) return {icon:'🛡️',desc:'Kunjungan kembali dan keputusan garansi'};
            if(t.includes('riwayat aktivitas')) return {icon:'🕒',desc:'Jejak update pada PKB ini'};
            if(t.includes('hapus pkb')) return {icon:'🗑️',desc:'Zona berbahaya — penghapusan permanen'};
            return {icon:'•',desc:'Klik untuk melihat rincian'};
        };

        const badgeFor=(card,title)=>{
            const t=normalize(title);
            if(t.includes('foto dokumentasi')){
                const count=card.querySelectorAll('.egmsm-photo-view').length;
                return count?`${count} foto`:'Kosong';
            }
            if(t.includes('riwayat aktivitas')){
                const count=card.querySelectorAll('.egmsm-timeline article').length;
                return count?`${count} update`:'Kosong';
            }
            if(t.includes('biaya pekerjaan') || t.includes('penggunaan sparepart')){
                const count=card.querySelectorAll('tbody tr').length;
                return count?`${count} item`:'Belum ada';
            }
            return '';
        };

        const saveState=()=>{
            const open=[...main.querySelectorAll(':scope > .egmsm-accordion-card.is-open')].map(card=>card.id);
            try{ sessionStorage.setItem(storageKey,JSON.stringify(open)); }catch(err){}
        };

        const usedIds=new Set([...document.querySelectorAll('[id]')].map(el=>el.id));
        const cards=[...main.children].filter(el=>el.classList&&el.classList.contains('egmsm-card'));
        const controllers=new Map();

        cards.forEach((card)=>{
            if(card.classList.contains('egmsm-info-edit')||card.classList.contains('egmsm-photo-edit-card')||card.classList.contains('egmsm-no-accordion')) return;
            if(card.dataset.egmsAccordion==='ready') return;

            const heading=card.querySelector('h2');
            if(!heading) return;
            const title=heading.textContent.trim();
            if(!title) return;

            if(!card.id){
                const base=`egms-panel-${slugify(title)}`;
                let candidate=base;
                let counter=2;
                while(usedIds.has(candidate)) candidate=`${base}-${counter++}`;
                card.id=candidate;
                usedIds.add(candidate);
            }

            const content=document.createElement('div');
            content.className='egmsm-accordion-content';
            [...card.childNodes].forEach(node=>content.appendChild(node));
            heading.classList.add('egmsm-accordion-original-heading');

            const meta=metaFor(title);
            const badge=badgeFor(content,title);
            const toggle=document.createElement('button');
            toggle.type='button';
            toggle.className='egmsm-accordion-toggle';
            toggle.setAttribute('aria-controls',`${card.id}-content`);
            toggle.innerHTML=`<span class="egmsm-accordion-icon" aria-hidden="true">${meta.icon}</span><span class="egmsm-accordion-copy"><span class="egmsm-accordion-title">${title.replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]))}</span><small>${meta.desc}</small></span>${badge?`<span class="egmsm-accordion-badge">${badge}</span>`:''}<span class="egmsm-accordion-chevron" aria-hidden="true">⌄</span>`;
            content.id=`${card.id}-content`;

            card.classList.add('egmsm-accordion-card');
            card.dataset.egmsAccordion='ready';
            card.append(toggle,content);

            const setOpen=(open,persist=true,closeOthers=false)=>{
                if(open&&closeOthers){
                    controllers.forEach((controller,otherCard)=>{
                        if(otherCard!==card&&otherCard.classList.contains('is-open')) controller(false,false,false);
                    });
                }
                card.classList.toggle('is-open',open);
                toggle.setAttribute('aria-expanded',open?'true':'false');
                content.hidden=!open;
                if(persist) saveState();
            };
            controllers.set(card,setOpen);

            const hash=window.location.hash;
            const hashTarget=hash?document.querySelector(hash):null;
            const requestedByHash=Boolean(hashTarget&&(hashTarget===card||card.contains(hashTarget)));
            const titleKey=normalize(title);
            const role=main.dataset.egmsRole||'admin';
            const defaultOpen=saved.length===0&&!hash&&(
                (role==='mechanic'&&titleKey.includes('update laporan'))||
                (role!=='mechanic'&&titleKey.includes('informasi pekerjaan'))
            );
            setOpen(requestedByHash||saved.includes(card.id)||defaultOpen,false,false);

            toggle.addEventListener('click',()=>setOpen(!card.classList.contains('is-open'),true,true));
        });

        const openTarget=(target,smooth=true)=>{
            if(!target) return false;
            const parent=target.classList?.contains('egmsm-accordion-card')?target:target.closest?.('.egmsm-accordion-card');
            if(parent&&controllers.has(parent)){
                controllers.get(parent)(true,true,true);
                window.setTimeout(()=>target.scrollIntoView({block:'start',behavior:smooth?'smooth':'auto'}),90);
                return true;
            }
            return false;
        };

        document.querySelectorAll('[data-egms-open-panel]').forEach(link=>{
            link.addEventListener('click',event=>{
                const hash=link.getAttribute('href')||'';
                if(!hash.startsWith('#')) return;
                const target=document.querySelector(hash);
                if(!target) return;
                event.preventDefault();
                openTarget(target,true);
            });
        });

        if(window.location.hash){
            const target=document.querySelector(window.location.hash);
            openTarget(target,false);
        }
    });
})();


// EGMS v5.2: ringkas form internal Kasir tanpa mengubah proses simpan.
(function(){
    const ready=(fn)=>document.readyState==='loading'?document.addEventListener('DOMContentLoaded',fn,{once:true}):fn();
    ready(()=>{
        document.querySelectorAll('.egmsm-cashier-panel').forEach(panel=>{
            const configs=[
                ['.egmsm-cashier-add-item','Tambah Item Tagihan','is-add-item',false],
                ['.egmsm-invoice-setting','Pengaturan Nota','is-invoice-setting',false],
                ['.egmsm-payment-form','Catat Pembayaran','is-payment',true]
            ];
            configs.forEach(([selector,label,className,open])=>{
                const form=panel.querySelector(selector);
                if(!form||form.closest('.egmsm-subpanel')) return;
                const details=document.createElement('details');
                details.className=`egmsm-subpanel ${className}`;
                details.open=Boolean(open);
                const summary=document.createElement('summary');
                summary.textContent=label;
                form.parentNode.insertBefore(details,form);
                details.append(summary,form);
            });
        });
    });
})();

// 5.3.5-beta.5: pilihan kamera/galeri + preview sebelum upload.
(()=>{
    const ready=(fn)=>{
        if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',fn,{once:true});
        else fn();
    };
    ready(()=>{
        document.querySelectorAll('.egmsm-photo-form').forEach(form=>{
            const inputs=[...form.querySelectorAll('[data-egms-photo-input]')];
            if(!inputs.length) return;
            const preview=form.querySelector('[data-egms-photo-preview]');
            const previewImage=preview?.querySelector('img');
            const previewTitle=preview?.querySelector('[data-egms-photo-preview-title]');
            const previewName=preview?.querySelector('[data-egms-photo-preview-name]');
            let objectUrl='';

            const clearPreviewUrl=()=>{
                if(objectUrl){ URL.revokeObjectURL(objectUrl); objectUrl=''; }
            };

            inputs.forEach(input=>{
                input.addEventListener('change',()=>{
                    const file=input.files&&input.files[0] ? input.files[0] : null;
                    if(!file) return;
                    inputs.forEach(other=>{
                        const option=other.closest('.egmsm-photo-source-option');
                        if(other!==input) other.value='';
                        option?.classList.toggle('is-selected',other===input);
                    });
                    clearPreviewUrl();
                    if(preview&&previewImage){
                        objectUrl=URL.createObjectURL(file);
                        previewImage.src=objectUrl;
                        if(previewTitle) previewTitle.textContent=input.dataset.egmsPhotoInput==='camera'?'Foto dari kamera siap diupload':'Foto dari galeri siap diupload';
                        if(previewName) previewName.textContent=file.name||'Foto terpilih';
                        preview.hidden=false;
                    }
                });
            });

            form.addEventListener('submit',e=>{
                const hasPhoto=inputs.some(input=>input.files&&input.files.length);
                if(hasPhoto) return;
                e.preventDefault();
                alert('Pilih foto dari Kamera atau Galeri terlebih dahulu.');
            });
            window.addEventListener('pagehide',clearPreviewUrl,{once:true});
        });
    });
})();


// Owner UI v2: one-tap menu expansion; only runs on the Owner Home.
(()=>{
    const ready=fn=>document.readyState==='loading'?document.addEventListener('DOMContentLoaded',fn,{once:true}):fn();
    ready(()=>{
        const extra=document.getElementById('egms-owner-extra');
        const buttons=[...document.querySelectorAll('[data-egms-owner-menu-toggle]')];
        if(!extra || !buttons.length) return;
        const setOpen=open=>{
            extra.hidden=!open;
            buttons.forEach(button=>button.setAttribute('aria-expanded',String(open)));
        };
        buttons.forEach(button=>button.addEventListener('click',()=>{
            const open=extra.hidden;
            setOpen(open);
            if(open && button.closest('.egmsm-owner-bottom-nav')){
                document.getElementById('egms-owner-menu')?.scrollIntoView({behavior:'smooth',block:'start'});
            }
        }));
        // When opened from another screen's bottom Menu link, keep it expanded.
        setOpen(!extra.hidden);
        if(!extra.hidden && window.location.hash==='#egms-owner-menu'){
            requestAnimationFrame(()=>document.getElementById('egms-owner-menu')?.scrollIntoView({block:'start'}));
        }
    });
})();

/* EGMS Phase 1: customer tracking links (no automatic message sending). */
(function(){
  if (window.egmsTrackingUiBound) return;
  window.egmsTrackingUiBound = true;
  document.addEventListener('click', async function(event){
    const copy = event.target.closest('[data-egms-copy-tracking]');
    if (copy) {
      const target = document.getElementById(copy.getAttribute('data-egms-copy-tracking'));
      if (!target) return;
      try {
        if (!navigator.clipboard || !navigator.clipboard.writeText) throw new Error('Clipboard tidak tersedia');
        await navigator.clipboard.writeText(target.value);
        const original = copy.textContent;
        copy.textContent = '✅ Tersalin';
        setTimeout(function(){copy.textContent = original;}, 1700);
      } catch (_) {
        target.focus(); target.select();
        copy.textContent = 'Pilih teks, lalu Salin';
      }
      return;
    }
    const revoke = event.target.closest('[data-egms-confirm-revoke]');
    if (revoke && !window.confirm('Nonaktifkan link tracking pelanggan ini? Link yang sudah dibagikan tidak bisa dibuka lagi.')) {
      event.preventDefault();
      return;
    }
    const rotate = event.target.closest('[data-egms-confirm-rotate]');
    if (rotate && rotate.textContent.indexOf('Buat Ulang') >= 0 && !window.confirm('Buat ulang link tracking? Link yang sebelumnya dibagikan ke pelanggan akan langsung tidak berlaku.')) {
      event.preventDefault();
    }
  });
})();

// v5.10.3: satu URL approval untuk preview, copy dan WhatsApp.
// Gunakan dataset URL dari PHP; jangan membangun ulang token atau mengubah query string.
(()=>{
    const approvalMessage = (url) =>
      'Halo, berikut permintaan persetujuan estimasi servis Edmond Auto Garage.\n' +
      'Silakan periksa rincian biaya, lalu pilih Setujui atau Tolak. Jangan teruskan tautan kepada pihak lain.\n\n' +
      'Link persetujuan:\n' + url;
    const getApprovalUrl = (btn) => {
      const panel = btn.closest('[data-egms-approval-panel]');
      const customer = panel && panel.querySelector('.egms-tracking-actions a[href][target="_blank"]');
      const url = customer ? customer.href : (btn.dataset.egmsApprovalUrl || '');
      try {
        const parsed = new URL(url, location.href);
        const expected = new URL(location.origin);
        if(parsed.origin !== expected.origin || parsed.protocol !== 'https:') return '';
        const value=parsed.searchParams.get('egms_approval');
        if(!value || !/^[1-9][0-9]*\.[a-f0-9]{64}$/.test(value)) return '';
        // URL tepat dari link preview, tidak menambah/mengubah parameter token.
        return parsed.href;
      } catch(e){return '';}
    };
    document.addEventListener('click',async (ev)=>{
      const btn=ev.target.closest('[data-egms-approval-wa],[data-egms-copy-approval-message],[data-egms-check-approval-link]');
      if(!btn) return;
      ev.preventDefault();
      const url=getApprovalUrl(btn);
      if(!url){alert('Link persetujuan tidak valid atau tidak sesuai domain. Buka ulang detail PKB dan periksa pengajuan aktif.');return;}
      if(btn.matches('[data-egms-check-approval-link]')){
        // Diagnostik membuka URL IDENTIK dengan yang akan disertakan pada pesan WA.
        window.open(url,'_blank','noopener,noreferrer');
        return;
      }
      const message=approvalMessage(url);
      if(btn.matches('[data-egms-copy-approval-message]')){
        try {
          if(!navigator.clipboard?.writeText) throw new Error('clipboard');
          await navigator.clipboard.writeText(message);
          alert('Pesan WA dengan link yang sama seperti halaman customer sudah disalin.');
        } catch(e){window.prompt('Salin pesan WA:',message);}
        return;
      }
      const raw=btn.dataset.egmsApprovalPhone || '';
      const phone=/^628\d{7,12}$/.test(raw) ? raw : '';
      const params=new URLSearchParams();
      if(phone) params.set('phone',phone);
      params.set('text',message);
      // Buka pada interaksi pengguna untuk mengurangi pemblokiran popup Android.
      window.location.href='https://api.whatsapp.com/send?'+params.toString();
    });
})();
