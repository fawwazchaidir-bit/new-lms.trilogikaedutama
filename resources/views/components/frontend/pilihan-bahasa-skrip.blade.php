{{--
    Pilihan bahasa (Indonesia/English): logika peramban. Disertakan SEKALI oleh components/frontend/navbar bila
    config('terjemahan.aktif') menyala. Terjemahan memakai Google Translate (Website Translator, element.js) yang DIMUAT MALAS:
    tidak ada permintaan ke Google selama pengunjung memakai Bahasa Indonesia; skrip Google baru disisipkan setelah pengunjung
    memilih English (cookie lms_bahasa=en), pada kunjungan itu dan kunjungan berikutnya sampai ia memilih Indonesia lagi.
    Cookie "googtrans" (/id/en) dipakai skrip Google untuk menerjemahkan halaman saat dimuat. Kembali ke Indonesia = hapus cookie + muat ulang.
--}}
<style>
    /* Antarmuka bawaan Google (bilah atas, balon, sorotan) disembunyikan: pilihan bahasa kita sendiri yang tampil. */
    iframe.goog-te-banner-frame, .goog-te-banner-frame.skiptranslate, iframe.skiptranslate, body > .skiptranslate, .goog-te-balloon-frame, #goog-gt-tt, .goog-tooltip,
    body > [class*="VIpgJd-"], iframe[class*="VIpgJd-"], .goog-te-spinner-pos { display: none !important; }
    .goog-text-highlight, [class*="VIpgJd-yAWNEb-VIpgJd-EIHYAb"] { background: none !important; box-shadow: none !important; }
    body { top: 0 !important; }
</style>
<script>
    (function () {
        var PILIHAN = 'lms_bahasa';
        var TARGET = 'en';
        var aman = location.protocol === 'https:' ? '; Secure' : '';

        function bacaKuki(nama) {
            var cocok = document.cookie.match(new RegExp('(?:^|; )' + nama + '=([^;]*)'));
            return cocok ? cocok[1] : null;
        }
        function tulisKuki(nama, nilai, hari) {
            document.cookie = nama + '=' + nilai + '; path=/' + (hari ? '; max-age=' + (hari * 86400) : '') + '; SameSite=Lax' + aman;
        }
        function hapusKuki(nama) {
            // Skrip Google menulis cookie googtrans pada host dan pada domain induk: hapus semua bentuknya.
            var bagian = location.hostname.split('.');
            var domain = [''];
            for (var i = 0; i < bagian.length - 1; i++) { domain.push('; domain=.' + bagian.slice(i).join('.')); }
            domain.push('; domain=' + location.hostname);
            domain.forEach(function (d) {
                document.cookie = nama + '=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT' + d;
            });
        }
        function sekarang() {
            return bacaKuki(PILIHAN) === TARGET ? TARGET : 'id';
        }
        function muatGoogle() {
            if (window.__lmsTerjemahanDimuat) { return; }
            window.__lmsTerjemahanDimuat = true;
            var wadah = document.createElement('div');
            wadah.id = 'google_translate_element';
            wadah.setAttribute('translate', 'no');
            wadah.style.display = 'none';
            document.body.appendChild(wadah);
            window.lmsTerjemahanSiap = function () {
                new google.translate.TranslateElement({ pageLanguage: 'id', includedLanguages: TARGET, autoDisplay: false }, 'google_translate_element');
            };
            var skrip = document.createElement('script');
            skrip.src = 'https://translate.google.com/translate_a/element.js?cb=lmsTerjemahanSiap';
            skrip.async = true;
            // Google tidak terjangkau (pemblokir iklan, jaringan kantor, negara pemblokir): kembali ke Indonesia dan beri tahu pilihan bahasa.
            skrip.onerror = function () {
                hapusKuki(PILIHAN);
                hapusKuki('googtrans');
                window.dispatchEvent(new CustomEvent('lms-bahasa-gagal'));
            };
            document.head.appendChild(skrip);
        }

        window.lmsBahasa = {
            sekarang: sekarang,
            pilih: function (kode) {
                if (kode === sekarang()) { return; }
                if (kode === TARGET) {
                    tulisKuki(PILIHAN, TARGET, 365);
                    tulisKuki('googtrans', '/id/' + TARGET, 0);
                } else {
                    hapusKuki(PILIHAN);
                    hapusKuki('googtrans');
                }
                location.reload();
            }
        };

        if (sekarang() === TARGET) {
            if (bacaKuki('googtrans') !== '/id/' + TARGET) { tulisKuki('googtrans', '/id/' + TARGET, 0); }
            if (document.body) { muatGoogle(); } else { document.addEventListener('DOMContentLoaded', muatGoogle); }
        }
    })();
</script>
