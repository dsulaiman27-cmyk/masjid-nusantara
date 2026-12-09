(function () {
  'use strict';

  const sidebar = document.getElementById('adminSidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const toggle = document.getElementById('sidebarToggle');

  function closeSidebar() {
    if (!sidebar || !overlay) return;
    sidebar.classList.remove('show');
    overlay.classList.remove('show');
    document.body.style.overflow = '';
  }

  if (toggle && sidebar && overlay) {
    toggle.addEventListener('click', function () {
      const isOpen = sidebar.classList.toggle('show');
      overlay.classList.toggle('show', isOpen);
      document.body.style.overflow = isOpen ? 'hidden' : '';
    });
    overlay.addEventListener('click', closeSidebar);
    sidebar.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () {
        if (window.innerWidth < 992) closeSidebar();
      });
    });
  }

  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!window.confirm(el.getAttribute('data-confirm') || 'Yakin ingin melanjutkan?')) {
        e.preventDefault();
      }
    });
  });

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const text = btn.getAttribute('data-copy');
      const done = function () {
        const original = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2"></i>';
        setTimeout(function () { btn.innerHTML = original; }, 1600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () { fallbackCopy(text, done); });
      } else {
        fallbackCopy(text, done);
      }
    });
  });

  function fallbackCopy(text, cb) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); cb(); } catch (e) {}
    document.body.removeChild(ta);
  }

  document.querySelectorAll('.amount-option').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const targetId = btn.getAttribute('data-target');
      const value = btn.getAttribute('data-value');
      document.querySelectorAll('.amount-option').forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      const input = document.getElementById(targetId);
      if (input) {
        input.value = value;
        input.dispatchEvent(new Event('input'));
      }
    });
  });

  document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
    input.addEventListener('change', function () {
      const target = document.querySelector(input.getAttribute('data-preview'));
      if (!target || !input.files || !input.files[0]) return;
      const file = input.files[0];
      if (!file.type.startsWith('image/')) {
        target.innerHTML = '<span class="text-muted small">File terpilih: ' + file.name + '</span>';
        return;
      }
      const reader = new FileReader();
      reader.onload = function (ev) {
        target.innerHTML = '<img src="' + ev.target.result + '" class="upload-preview" alt="Pratinjau">';
      };
      reader.readAsDataURL(file);
    });
  });

  document.querySelectorAll('.alert-auto').forEach(function (alert) {
    setTimeout(function () {
      alert.classList.add('fade');
      setTimeout(function () { alert.remove(); }, 400);
    }, 6500);
  });

  const countdown = document.getElementById('prayerCountdown');
  if (countdown) {
    let prayers = [];
    try { prayers = JSON.parse(countdown.getAttribute('data-prayers') || '[]'); } catch (e) {}

    function updateCountdown() {
      if (!prayers.length) return;
      const now = Date.now();
      let next = prayers.find(function (p) { return p.ts * 1000 > now; });
      if (!next) next = prayers[0];
      let diff = Math.max(0, next.ts * 1000 - now);
      const totalSec = Math.floor(diff / 1000);
      const h = String(Math.floor(totalSec / 3600)).padStart(2, '0');
      const m = String(Math.floor((totalSec % 3600) / 60)).padStart(2, '0');
      const s = String(totalSec % 60).padStart(2, '0');
      const nameEl = document.getElementById('nextPrayerName');
      const timeEl = document.getElementById('nextPrayerTime');
      const cdEl = document.getElementById('nextPrayerCountdown');
      if (nameEl) nameEl.textContent = next.name;
      if (timeEl) timeEl.textContent = next.time;
      if (cdEl) cdEl.textContent = h + ':' + m + ':' + s;
      const dateEl = document.getElementById('nextPrayerDate');
      if (dateEl) dateEl.textContent = next.label || '';
    }
    updateCountdown();
    setInterval(updateCountdown, 1000);
  }

  const needle = document.getElementById('qiblaNeedle');
  const degreesEl = document.getElementById('qiblaDegrees');
  const statusEl = document.getElementById('qiblaStatus');
  const enableBtn = document.getElementById('enableCompass');

  if (needle) {
    const bearing = parseFloat(needle.getAttribute('data-bearing') || '295');
    let heading = null;

    function render() {
      let rotation = bearing;
      if (heading !== null && !isNaN(heading)) {
        rotation = bearing - heading;
      }
      needle.style.transform = 'rotate(' + rotation + 'deg)';
    }
    render();

    function onOrientation(e) {
      let value = null;
      if (typeof e.webkitCompassHeading === 'number') {
        value = e.webkitCompassHeading;
      } else if (typeof e.alpha === 'number') {
        value = 360 - e.alpha;
      }
      if (value !== null) {
        heading = value;
        if (degreesEl) degreesEl.textContent = Math.round((bearing - value + 360) % 360) + '°';
        if (statusEl) statusEl.textContent = 'Kompas aktif. Arahkan panah ke atas lalu putar perangkat hingga panah menunjuk Ka\'bah.';
        render();
      }
    }

    if (enableBtn) {
      enableBtn.addEventListener('click', async function () {
        try {
          if (typeof DeviceOrientationEvent !== 'undefined' && typeof DeviceOrientationEvent.requestPermission === 'function') {
            const permission = await DeviceOrientationEvent.requestPermission();
            if (permission !== 'granted') {
              if (statusEl) statusEl.textContent = 'Izin sensor kompas ditolak. Gunakan arah bearing sebagai panduan.';
              return;
            }
          }
          window.addEventListener('deviceorientation', onOrientation, true);
          if (statusEl) statusEl.textContent = 'Menunggu data kompas...';
        } catch (err) {
          if (statusEl) statusEl.textContent = 'Sensor kompas tidak tersedia di perangkat ini. Ikuti arah ' + Math.round(bearing) + '° dari utara.';
        }
      });
    }
  }

  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });

  const donationType = document.getElementById('donationType');
  const donationNotes = document.getElementById('donationNotes');
  if (donationType && donationNotes) {
    const hints = {
      infak: 'Infak digunakan untuk kebutuhan operasional masjid dan dakwah.',
      sedekah: 'Sedekah disalurkan untuk membantu jamaah dan kegiatan sosial.',
      zakat: 'Zakat dikelola sesuai ketentuan syariat dan disalurkan kepada mustahik.',
      wakaf: 'Wakaf dikelola sebagai dana abadi dan aset umat.',
      pembangunan: 'Donasi pembangunan untuk perawatan dan pengembangan fasilitas masjid.',
      kurban: 'Pembayaran kurban akan dicatat dalam program kurban masjid.'
    };
    donationType.addEventListener('change', function () {
      donationNotes.textContent = hints[donationType.value] || '';
    });
  }

  const zakatCalc = document.getElementById('zakatCalculator');
  if (zakatCalc) {
    const harta = document.getElementById('zakatHarta');
    const harga = document.getElementById('zakatHargaEmas');
    const hasil = document.getElementById('zakatHasil');
    const nisabEl = document.getElementById('zakatNisab');
    const btn = document.getElementById('hitungZakat');
    if (btn) {
      btn.addEventListener('click', function () {
        const total = parseFloat(harta.value || '0');
        const gold = parseFloat(harga.value || '0');
        const nisab = gold * 85;
        if (nisabEl) nisabEl.textContent = 'Nisab (85 gr emas): Rp ' + nisab.toLocaleString('id-ID');
        if (total >= nisab && total > 0) {
          const zakat = total * 0.025;
          hasil.innerHTML = '<div class="label">Zakat maal yang perlu ditunaikan</div><div class="amount">Rp ' + zakat.toLocaleString('id-ID', { maximumFractionDigits: 0 }) + '</div><div class="small mt-2 text-white-50">2,5% dari harta yang telah mencapai nisab.</div>';
        } else {
          hasil.innerHTML = '<div class="label">Hasil perhitungan</div><div class="amount">Belum wajib</div><div class="small mt-2 text-white-50">Harta belum mencapai nisab 85 gram emas.</div>';
        }
      });
    }
  }
})();
