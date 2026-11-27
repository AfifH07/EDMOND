(function(){
  'use strict';

  function toRad(v){ return v * Math.PI / 180; }
  function distanceMeters(lat1,lng1,lat2,lng2){
    var R=6371000;
    var p1=toRad(lat1), p2=toRad(lat2);
    var dp=toRad(lat2-lat1), dl=toRad(lng2-lng1);
    var a=Math.sin(dp/2)*Math.sin(dp/2)+Math.cos(p1)*Math.cos(p2)*Math.sin(dl/2)*Math.sin(dl/2);
    return R * 2 * Math.atan2(Math.sqrt(a),Math.sqrt(1-a));
  }

  function initForm(form){
    var gpsButton = form.querySelector('[data-gps-button]');
    var gpsStatus = form.querySelector('[data-gps-status]');
    var lat = form.querySelector('input[name="lat"]');
    var lng = form.querySelector('input[name="lng"]');
    var accuracy = form.querySelector('input[name="accuracy"]');
    var selfie = form.querySelector('input[name="selfie"]');
    var submit = form.querySelector('.eoms-att-submit');
    var hasLocation = false;
    var geofenceEnabled = form.dataset.geofenceEnabled === '1';
    var workshopLat = parseFloat(form.dataset.workshopLat || '0');
    var workshopLng = parseFloat(form.dataset.workshopLng || '0');
    var radius = parseFloat(form.dataset.radius || '100');
    var maxAccuracy = parseFloat(form.dataset.maxAccuracy || '100');
    var locationAllowed = !geofenceEnabled;

    function refreshSubmit(){
      var hasSelfie = selfie && selfie.files && selfie.files.length > 0;
      if(submit) submit.disabled = !(hasLocation && hasSelfie && locationAllowed);
    }

    if(selfie){
      selfie.addEventListener('change', refreshSubmit);
    }

    if(gpsButton){
      gpsButton.addEventListener('click', function(){
        if(!navigator.geolocation){
          gpsStatus.textContent = 'Browser tidak mendukung GPS.';
          gpsStatus.className = 'eoms-gps-status error';
          return;
        }
        if(geofenceEnabled && (!workshopLat || !workshopLng)){
          gpsStatus.textContent = 'Titik bengkel belum diatur oleh Owner. Hubungi Owner.';
          gpsStatus.className = 'eoms-gps-status error';
          return;
        }

        gpsButton.disabled = true;
        gpsStatus.textContent = 'Mengambil lokasi GPS presisi tinggi...';
        gpsStatus.className = 'eoms-gps-status loading';

        navigator.geolocation.getCurrentPosition(function(pos){
          var plat=pos.coords.latitude;
          var plng=pos.coords.longitude;
          var acc=Math.round(pos.coords.accuracy || 0);
          lat.value = plat.toFixed(7);
          lng.value = plng.toFixed(7);
          accuracy.value = acc;
          hasLocation = true;

          if(geofenceEnabled){
            if(acc > maxAccuracy){
              locationAllowed=false;
              gpsStatus.textContent='GPS belum cukup akurat · ±'+acc+' m. Maksimal ±'+Math.round(maxAccuracy)+' m. Coba dekat jendela/area terbuka.';
              gpsStatus.className='eoms-gps-status error';
            } else {
              var dist=distanceMeters(plat,plng,workshopLat,workshopLng);
              if(dist <= radius){
                locationAllowed=true;
                gpsStatus.textContent='Lokasi valid · '+Math.round(dist)+' m dari bengkel · akurasi ±'+acc+' m';
                gpsStatus.className='eoms-gps-status success';
              } else {
                locationAllowed=false;
                gpsStatus.textContent='Di luar area absensi · '+Math.round(dist)+' m dari bengkel. Batas '+Math.round(radius)+' m.';
                gpsStatus.className='eoms-gps-status error';
              }
            }
          } else {
            locationAllowed=true;
            gpsStatus.textContent = 'Lokasi siap · akurasi ±' + acc + ' m';
            gpsStatus.className = 'eoms-gps-status success';
          }

          gpsButton.textContent = 'Perbarui Lokasi GPS';
          gpsButton.disabled = false;
          refreshSubmit();
        }, function(err){
          hasLocation = false;
          locationAllowed = false;
          var msg = 'Lokasi gagal diambil.';
          if(err && err.code === 1) msg = 'Izin lokasi ditolak. Aktifkan izin lokasi untuk edmondautogarage.com.';
          else if(err && err.code === 2) msg = 'Lokasi tidak tersedia. Aktifkan GPS lalu coba lagi.';
          else if(err && err.code === 3) msg = 'Pengambilan lokasi terlalu lama. Coba lagi di area terbuka.';
          gpsStatus.textContent = msg;
          gpsStatus.className = 'eoms-gps-status error';
          gpsButton.disabled = false;
          refreshSubmit();
        }, {
          enableHighAccuracy: true,
          timeout: 20000,
          maximumAge: 0
        });
      });
    }

    form.addEventListener('submit', function(e){
      if(!hasLocation){
        e.preventDefault();
        gpsStatus.textContent = 'Ambil lokasi GPS terlebih dahulu.';
        gpsStatus.className = 'eoms-gps-status error';
        return;
      }
      if(!locationAllowed){
        e.preventDefault();
        gpsStatus.textContent = geofenceEnabled ? 'Lokasi belum memenuhi syarat area absensi.' : 'Lokasi belum siap.';
        gpsStatus.className = 'eoms-gps-status error';
        return;
      }
      if(!selfie || !selfie.files || !selfie.files.length){
        e.preventDefault();
        gpsStatus.textContent = 'Selfie wajib dipilih.';
        gpsStatus.className = 'eoms-gps-status error';
        return;
      }
      if(submit){
        submit.disabled = true;
        submit.textContent = 'Menyimpan...';
      }
    });
  }


  function initPhotoGallery(){
    var links = Array.prototype.slice.call(document.querySelectorAll('.eoms-photo-link[data-photo-url]'));
    if(!links.length) return;

    var viewer=document.createElement('div');
    viewer.className='eoms-photo-viewer';
    viewer.setAttribute('aria-hidden','true');
    viewer.innerHTML=''
      +'<div class="eoms-photo-viewer-inner" role="dialog" aria-modal="true" aria-label="Galeri selfie absensi">'
      +  '<div class="eoms-photo-viewer-top">'
      +    '<div class="eoms-photo-viewer-meta"><b data-photo-name></b><span data-photo-nik></span></div>'
      +    '<button type="button" class="eoms-photo-close" aria-label="Tutup foto">×</button>'
      +  '</div>'
      +  '<div class="eoms-photo-viewer-image-wrap"><img alt="Selfie absensi" data-photo-image></div>'
      +  '<div class="eoms-photo-viewer-nav">'
      +    '<button type="button" class="eoms-photo-navbtn" data-photo-prev aria-label="Foto sebelumnya">‹</button>'
      +    '<span class="eoms-photo-counter" data-photo-counter></span>'
      +    '<button type="button" class="eoms-photo-navbtn" data-photo-next aria-label="Foto berikutnya">›</button>'
      +  '</div>'
      +'</div>';
    document.body.appendChild(viewer);

    var image=viewer.querySelector('[data-photo-image]');
    var nameEl=viewer.querySelector('[data-photo-name]');
    var nikEl=viewer.querySelector('[data-photo-nik]');
    var counter=viewer.querySelector('[data-photo-counter]');
    var closeBtn=viewer.querySelector('.eoms-photo-close');
    var prevBtn=viewer.querySelector('[data-photo-prev]');
    var nextBtn=viewer.querySelector('[data-photo-next]');
    var current=0;
    var open=false;
    var pushed=false;
    var touchX=null;
    var touchY=null;

    function render(){
      if(!links.length) return;
      if(current<0) current=links.length-1;
      if(current>=links.length) current=0;
      var link=links[current];
      image.src=link.getAttribute('data-photo-url') || link.href;
      nameEl.textContent=link.getAttribute('data-photo-name') || 'Selfie Absensi';
      nikEl.textContent=link.getAttribute('data-photo-nik') || '';
      counter.textContent=(current+1)+' / '+links.length;
      prevBtn.style.visibility=links.length>1?'visible':'hidden';
      nextBtn.style.visibility=links.length>1?'visible':'hidden';
    }

    function openViewer(index){
      current=index;
      render();
      open=true;
      viewer.classList.add('is-open');
      viewer.setAttribute('aria-hidden','false');
      document.body.classList.add('eoms-photo-viewer-open');

      // Tambahkan satu riwayat lokal. Tombol Back Android akan menutup galeri,
      // bukan meninggalkan halaman EOMS.
      if(!pushed){
        try{
          history.pushState({eomsPhotoGallery:true},document.title,window.location.href);
          pushed=true;
        }catch(e){}
      }
    }

    function closeViewer(fromPopState){
      if(!open) return;
      open=false;
      viewer.classList.remove('is-open');
      viewer.setAttribute('aria-hidden','true');
      document.body.classList.remove('eoms-photo-viewer-open');
      image.removeAttribute('src');

      if(!fromPopState && pushed){
        pushed=false;
        history.back();
      }else if(fromPopState){
        pushed=false;
      }
    }

    function move(delta){
      if(!open || links.length<2) return;
      current=(current+delta+links.length)%links.length;
      render();
    }

    links.forEach(function(link,index){
      link.addEventListener('click',function(e){
        e.preventDefault();
        openViewer(index);
      });
    });

    closeBtn.addEventListener('click',function(){ closeViewer(false); });
    prevBtn.addEventListener('click',function(){ move(-1); });
    nextBtn.addEventListener('click',function(){ move(1); });

    viewer.addEventListener('click',function(e){
      if(e.target===viewer || e.target.classList.contains('eoms-photo-viewer-image-wrap')) closeViewer(false);
    });

    viewer.addEventListener('touchstart',function(e){
      if(!open || !e.changedTouches || !e.changedTouches.length) return;
      touchX=e.changedTouches[0].clientX;
      touchY=e.changedTouches[0].clientY;
    },{passive:true});

    viewer.addEventListener('touchend',function(e){
      if(touchX===null || !e.changedTouches || !e.changedTouches.length) return;
      var dx=e.changedTouches[0].clientX-touchX;
      var dy=e.changedTouches[0].clientY-touchY;
      touchX=null; touchY=null;
      if(Math.abs(dx)>55 && Math.abs(dx)>Math.abs(dy)*1.15){
        move(dx<0?1:-1);
      }
    },{passive:true});

    document.addEventListener('keydown',function(e){
      if(!open) return;
      if(e.key==='Escape') closeViewer(false);
      if(e.key==='ArrowLeft') move(-1);
      if(e.key==='ArrowRight') move(1);
    });

    window.addEventListener('popstate',function(){
      if(open){
        closeViewer(true);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function(){
    document.querySelectorAll('[data-eoms-attendance]').forEach(initForm);
    initPhotoGallery();
  });
})();
