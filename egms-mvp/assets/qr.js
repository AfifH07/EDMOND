(function(){
    'use strict';

    var CLABEL_SIZE_KEY='egms_clabel_label_size_v1';
    var CLABEL_SPP_UUID='00001101-0000-1000-8000-00805f9b34fb';
    var DOTS_PER_MM=8;
    var clabelBusy=false;

    function renderQr(box){
        if(!box || typeof QRCode==='undefined' || box.dataset.rendered==='1') return;
        var url=box.dataset.url||'';
        if(!url) return;
        box.innerHTML='';
        new QRCode(box,{text:url,width:230,height:230,colorDark:'#0f172a',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M});
        box.dataset.rendered='1';
    }

    function qrDataUrl(box){
        if(!box) return '';
        var canvas=box.querySelector('canvas');
        if(canvas) return canvas.toDataURL('image/png');
        var img=box.querySelector('img');
        return img?img.src:'';
    }

    function sleep(ms){return new Promise(function(resolve){setTimeout(resolve,ms);});}

    function setCLabelStatus(card,message,state){
        if(!card) return;
        var status=card.querySelector('[data-egms-clabel-status]');
        if(!status) return;
        status.textContent=message;
        status.dataset.state=state||'idle';
    }

    function getSavedSize(){
        try{return localStorage.getItem(CLABEL_SIZE_KEY)||'50x30';}catch(e){return '50x30';}
    }

    function saveSize(value){
        try{localStorage.setItem(CLABEL_SIZE_KEY,value);}catch(e){}
    }

    function parseSize(value){
        var match=String(value||'').match(/^(40|50)x(30|40)$/);
        if(!match) return {widthMm:50,heightMm:30};
        return {widthMm:Number(match[1]),heightMm:Number(match[2])};
    }

    function initCLabelTools(card){
        if(!card) return;
        var select=card.querySelector('[data-egms-clabel-size]');
        if(select){
            var saved=getSavedSize();
            if(Array.prototype.some.call(select.options,function(o){return o.value===saved;})) select.value=saved;
        }
        refreshCLabelPermission(card);
    }

    async function refreshCLabelPermission(card){
        if(!card) return;
        if(!window.isSecureContext){
            setCLabelStatus(card,'Direct print perlu HTTPS.','error');
            return;
        }
        if(!('serial' in navigator)){
            setCLabelStatus(card,'Web Serial belum tersedia · buka EGMS di Chrome Android terbaru.','error');
            return;
        }
        try{
            var ports=await navigator.serial.getPorts();
            var btPorts=ports.filter(function(port){
                try{return !!(port.getInfo&&port.getInfo().bluetoothServiceClassId);}catch(e){return true;}
            });
            if(btPorts.length){
                setCLabelStatus(card,'CLabel siap · izin Bluetooth tersimpan.','ready');
            }else{
                setCLabelStatus(card,'Print pertama: pilih CT221B satu kali.','idle');
            }
        }catch(err){
            setCLabelStatus(card,'Bluetooth siap dipilih saat Print.','idle');
        }
    }

    function sourceQrCanvas(card){
        var box=card&&card.querySelector('[data-egms-qr]');
        renderQr(box);
        if(!box) return null;
        var canvas=box.querySelector('canvas');
        if(canvas) return canvas;
        return null;
    }

    function cleanLabelText(value,fallback){
        var text=String(value||'').replace(/\s+/g,' ').trim();
        return text||fallback||'-';
    }

    function fitFont(ctx,text,maxWidth,maxSize,minSize,weight){
        var size=maxSize;
        while(size>minSize){
            ctx.font=(weight||'700')+' '+size+'px Arial, sans-serif';
            if(ctx.measureText(text).width<=maxWidth) break;
            size-=1;
        }
        ctx.font=(weight||'700')+' '+size+'px Arial, sans-serif';
        return size;
    }

    function wrapText(ctx,text,maxWidth,maxLines){
        var words=cleanLabelText(text,'-').split(' ');
        var lines=[];
        var line='';
        words.forEach(function(word){
            var probe=line?line+' '+word:word;
            if(ctx.measureText(probe).width<=maxWidth || !line){
                line=probe;
            }else{
                lines.push(line);
                line=word;
            }
        });
        if(line) lines.push(line);
        if(lines.length>maxLines){
            lines=lines.slice(0,maxLines);
            var last=lines[maxLines-1];
            while(last.length>1 && ctx.measureText(last+'…').width>maxWidth) last=last.slice(0,-1);
            lines[maxLines-1]=last+'…';
        }
        return lines;
    }

    function buildLabelCanvas(card,button,size){
        var qrCanvas=sourceQrCanvas(card);
        if(!qrCanvas) throw new Error('QR belum selesai dibuat. Tekan Print sekali lagi.');

        var width=size.widthMm*DOTS_PER_MM;
        var height=size.heightMm*DOTS_PER_MM;
        var canvas=document.createElement('canvas');
        canvas.width=width;
        canvas.height=height;
        var ctx=canvas.getContext('2d',{willReadFrequently:true});
        ctx.fillStyle='#ffffff';
        ctx.fillRect(0,0,width,height);
        ctx.fillStyle='#000000';
        ctx.textBaseline='top';

        var margin=8;
        var qrSize=Math.min(height-18,Math.floor(width*(size.widthMm===40?0.49:0.53)));
        qrSize=Math.max(136,qrSize);
        var qrX=margin;
        var qrY=Math.floor((height-qrSize)/2);
        ctx.imageSmoothingEnabled=false;
        ctx.drawImage(qrCanvas,qrX,qrY,qrSize,qrSize);

        var textX=qrX+qrSize+10;
        var textW=width-textX-margin;
        var y=10;
        var caseCode=cleanLabelText(button.dataset.caseCode,'PKB');
        var plate=cleanLabelText(button.dataset.plate,'TANPA NOPOL');
        var customer=cleanLabelText(button.dataset.customer,'CUSTOMER');
        var vehicle=cleanLabelText(button.dataset.vehicle,'');

        ctx.font='700 12px Arial, sans-serif';
        ctx.fillText('EDMOND AUTO GARAGE',textX,y,Math.max(10,textW));
        y+=22;

        ctx.font='700 10px Arial, sans-serif';
        ctx.fillText('PKB',textX,y);
        y+=13;
        var caseSize=fitFont(ctx,caseCode,textW,size.widthMm===40?17:20,11,'800');
        ctx.fillText(caseCode,textX,y,textW);
        y+=caseSize+12;

        ctx.font='700 10px Arial, sans-serif';
        ctx.fillText('NOPOL',textX,y);
        y+=13;
        var plateSize=fitFont(ctx,plate,textW,size.widthMm===40?18:23,12,'900');
        ctx.fillText(plate,textX,y,textW);
        y+=plateSize+10;

        if(customer && y<height-42){
            ctx.font='700 9px Arial, sans-serif';
            ctx.fillText('CUSTOMER',textX,y);
            y+=11;
            var customerSize=fitFont(ctx,customer,textW,size.widthMm===40?13:15,9,'800');
            var customerLines=wrapText(ctx,customer,textW,size.heightMm>=40?2:1);
            customerLines.forEach(function(line){
                if(y<=height-28){ctx.fillText(line,textX,y,textW);y+=customerSize+3;}
            });
            y+=2;
        }

        if(vehicle && y<height-24){
            ctx.font='700 10px Arial, sans-serif';
            var lines=wrapText(ctx,vehicle,textW,size.heightMm>=40?2:1);
            lines.forEach(function(line){
                if(y<=height-14){ctx.fillText(line,textX,y,textW);y+=13;}
            });
        }

        ctx.font='700 9px Arial, sans-serif';
        ctx.textBaseline='bottom';
        ctx.fillText('SCAN → DETAIL PKB',textX,height-7,textW);
        return canvas;
    }

    function canvasToMono(canvas){
        var ctx=canvas.getContext('2d',{willReadFrequently:true});
        var rgba=ctx.getImageData(0,0,canvas.width,canvas.height).data;
        var widthBytes=Math.ceil(canvas.width/8);
        var mono=new Uint8Array(widthBytes*canvas.height);
        mono.fill(0xff); // CT221B reference renderer: white=1, black=0.
        for(var y=0;y<canvas.height;y++){
            for(var x=0;x<canvas.width;x++){
                var p=(y*canvas.width+x)*4;
                var alpha=rgba[p+3]/255;
                var lum=(0.299*rgba[p]+0.587*rgba[p+1]+0.114*rgba[p+2])*alpha+255*(1-alpha);
                if(lum<180){
                    var idx=y*widthBytes+(x>>3);
                    mono[idx]&=~(0x80>>(x&7));
                }
            }
        }
        return mono;
    }

    function concatBytes(parts){
        var length=parts.reduce(function(sum,p){return sum+p.length;},0);
        var out=new Uint8Array(length);
        var offset=0;
        parts.forEach(function(p){out.set(p,offset);offset+=p.length;});
        return out;
    }

    function buildSetupBytes(size){
        if(size.widthMm===40 && size.heightMm===30){
            return new TextEncoder().encode('SIZE 40 mm,30 mm\r\n\nGAP 2 mm,0 mm\r\nDIRECTION 0,0\r\nREFERENCE 0,0\r\nDENSITY 8\r\nOFFSET 0 mm\r\nSPEED 3\r\nCLS\r\n');
        }
        var setup=[
            'SIZE '+size.widthMm+' mm,'+size.heightMm+' mm',
            '',
            'GAP 2 mm,0 mm',
            'DIRECTION 0,0',
            'REFERENCE 0,0',
            'DENSITY 8',
            'OFFSET 0 mm',
            'SPEED 3',
            'CLS',
            ''
        ].join('\r\n');
        return new TextEncoder().encode(setup);
    }

    function buildBitmapBytes(mono,size){
        var heightDots=size.heightMm*DOTS_PER_MM;
        // At 203 dpi (8 dots/mm), width bytes numerically equals width in mm.
        var widthBytes=size.widthMm;
        var header=new TextEncoder().encode('BITMAP 0,0,'+widthBytes+','+heightDots+',1,');
        var suffix=new TextEncoder().encode('\r\nPRINT 1,1\r\n');
        return concatBytes([header,mono,suffix]);
    }

    async function getCLabelPort(){
        var ports=await navigator.serial.getPorts();
        var bt=ports.filter(function(port){
            try{
                var info=port.getInfo?port.getInfo():{};
                return !!info.bluetoothServiceClassId;
            }catch(e){return true;}
        });
        if(bt.length) return bt[0];
        // CT221B Android path uses Bluetooth Classic Serial Port Profile (SPP).
        return navigator.serial.requestPort({filters:[{bluetoothServiceClassId:CLABEL_SPP_UUID}]});
    }

    async function writeInChunks(writer,data,chunkSize,delayMs){
        for(var i=0;i<data.length;i+=chunkSize){
            await writer.write(data.slice(i,Math.min(i+chunkSize,data.length)));
            if(i+chunkSize<data.length && delayMs) await sleep(delayMs);
        }
    }

    async function printCLabel(button){
        var card=button.closest('.egmsm-qr-card');
        if(!card) return;
        if(clabelBusy) return;
        if(!window.isSecureContext){alert('Direct print Bluetooth perlu HTTPS. Buka EGMS dari alamat https://edmondautogarage.com.');return;}
        if(!('serial' in navigator)){
            alert('Browser ini belum mendukung direct print Bluetooth. Buka EGMS memakai Google Chrome Android terbaru (bukan browser di dalam WhatsApp/Instagram).');
            return;
        }

        var select=card.querySelector('[data-egms-clabel-size]');
        var size=parseSize(select?select.value:getSavedSize());
        saveSize(size.widthMm+'x'+size.heightMm);
        var previous=button.textContent;
        var port=null;
        var writer=null;
        clabelBusy=true;
        button.disabled=true;
        button.textContent='⏳ Menyiapkan label...';
        setCLabelStatus(card,'Menyiapkan QR dan data PKB...','busy');

        try{
            var labelCanvas=buildLabelCanvas(card,button,size);
            var mono=canvasToMono(labelCanvas);
            var expected=size.widthMm*(size.heightMm*DOTS_PER_MM);
            if(mono.length!==expected) throw new Error('Ukuran bitmap tidak sesuai ('+mono.length+' / '+expected+').');

            setCLabelStatus(card,'Menghubungkan CT221B...','busy');
            button.textContent='🔗 Menghubungkan CLabel...';
            port=await getCLabelPort();
            await port.open({baudRate:9600,bufferSize:65536});
            writer=port.writable.getWriter();

            button.textContent='🖨️ Mencetak...';
            setCLabelStatus(card,'Mengirim label ke CT221B...','busy');
            await writer.write(buildSetupBytes(size));
            await sleep(60);
            await writer.write(buildBitmapBytes(mono,size));
            await sleep(250);

            setCLabelStatus(card,'Berhasil dikirim · label seharusnya tercetak.','success');
            button.textContent='✅ Terkirim';
            await sleep(900);
        }catch(err){
            console.error('EGMS CLabel print error',err);
            var message=(err&&err.message)?err.message:String(err||'Gagal mencetak.');
            if(err&&err.name==='NotFoundError'){
                message='Printer belum dipilih. Nyalakan CT221B lalu pilih printer pada daftar Bluetooth.';
            }else if(err&&err.name==='NotAllowedError'){
                message='Izin printer ditolak. Tekan Print lagi lalu izinkan CT221B.';
            }else if(/open|port|network|device|bluetooth|serial/i.test(message)){
                message+=' Pastikan CT221B menyala dan aplikasi CLabel tidak sedang terhubung ke printer.';
            }
            setCLabelStatus(card,'Gagal: '+message,'error');
            alert('Print CLabel gagal.\n\n'+message);
        }finally{
            try{if(writer){writer.releaseLock();writer=null;}}catch(e){}
            try{if(port&&port.readable&&port.readable.locked){/* jangan paksa close saat stream reader lain aktif */}}catch(e){}
            try{if(port) await port.close();}catch(e){}
            button.disabled=false;
            button.textContent=previous;
            clabelBusy=false;
        }
    }

    function init(){
        document.querySelectorAll('[data-egms-qr]').forEach(renderQr);
        document.querySelectorAll('.egmsm-qr-card').forEach(initCLabelTools);
    }

    document.addEventListener('DOMContentLoaded',init);
    if(document.readyState!=='loading') init();

    document.addEventListener('change',function(e){
        var select=e.target.closest&&e.target.closest('[data-egms-clabel-size]');
        if(select) saveSize(select.value);
    });

    document.addEventListener('click',async function(e){
        var print=e.target.closest('[data-egms-clabel-print]');
        if(print){
            e.preventDefault();
            await printCLabel(print);
            return;
        }
        var download=e.target.closest('[data-egms-qr-download]');
        if(download){
            e.preventDefault();
            var card=download.closest('.egmsm-qr-card');
            var box=card&&card.querySelector('[data-egms-qr]');
            renderQr(box);
            var data=qrDataUrl(box);
            if(!data){alert('QR belum selesai dibuat. Coba tekan sekali lagi.');return;}
            var link=document.createElement('a');
            link.href=data;
            link.download=(box.dataset.filename||'QR-PKB.png');
            document.body.appendChild(link);link.click();link.remove();
            return;
        }
        var share=e.target.closest('[data-egms-qr-share]');
        if(share){
            e.preventDefault();
            var url=share.dataset.url||'';
            var title=share.dataset.title||'Riwayat PKB EGMS';
            var text='Scan atau buka tautan ini untuk melihat riwayat pekerjaan dan status garansi dalam mode baca saja.';
            try{
                if(navigator.share){await navigator.share({title:title,text:text,url:url});return;}
                if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(url);alert('Tautan QR berhasil disalin.');return;}
            }catch(err){if(err&&err.name==='AbortError')return;}
            window.prompt('Salin tautan QR PKB:',url);
        }
    });

    function pad(n){return String(n).padStart(2,'0');}
    function addDays(dateString,days){
        if(!dateString || !days) return '';
        var parts=dateString.split('-');
        if(parts.length!==3) return '';
        var d=new Date(Number(parts[0]),Number(parts[1])-1,Number(parts[2]));
        d.setDate(d.getDate()+Number(days));
        return d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
    }
    document.addEventListener('input',function(e){
        if(!e.target.matches('[data-egms-completion-date],[data-egms-warranty-days]')) return;
        var form=e.target.closest('.egmsm-warranty-form');
        if(!form) return;
        var completion=form.querySelector('[data-egms-completion-date]');
        var days=form.querySelector('[data-egms-warranty-days]');
        var until=form.querySelector('[data-egms-warranty-until]');
        if(completion&&days&&until&&completion.value&&Number(days.value)>=0){
            until.value=addDays(completion.value,Number(days.value));
        }
    });
})();
