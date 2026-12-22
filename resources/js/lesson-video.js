// Pemutar video kelas (Paket C7): memantau iframe YouTube lewat IFrame API.
// Dimuat hanya pada lesson video YouTube lewat @push('scripts') di classroom/show.blade.php.

const API_SRC = 'https://www.youtube.com/iframe_api';
const API_TIMEOUT_MS = 15000;
const API_POLL_MS = 200;

// Pesan error untuk siswa (kode resmi IFrame API). Kode asli selalu dicatat ke console untuk bahan laporan.
const ERROR_MESSAGES = {
    100: 'Video tidak ditemukan atau berstatus Pribadi. Silakan hubungi instruktur.',
    101: 'Pemilik video menonaktifkan penyematan. Silakan hubungi instruktur.',
    150: 'Pemilik video menonaktifkan penyematan. Silakan hubungi instruktur.',
    153: 'Pemutar tidak dapat memverifikasi sumber halaman (referrer). Muat ulang halaman atau hubungi admin.',
};
const ERROR_FALLBACK = 'Video sedang bermasalah. Hubungi admin.';

const apiReady = () => !!(window.YT && typeof window.YT.Player === 'function');

let apiPromise = null;

// Satu pemuat untuk semua pemanggil. Aman bila `window.YT` sudah ada tetapi `YT.Player` belum siap
// (skrip lain/pemuatan sebelumnya masih berjalan): pemanggil mengantre sampai `YT.Player` benar-benar ada.
function loadYouTubeApi() {
    if (apiPromise) return apiPromise;

    apiPromise = new Promise((resolve, reject) => {
        if (apiReady()) {
            resolve(window.YT);
            return;
        }

        let settled = false;
        let pollTimer = null;
        let timeoutTimer = null;

        const finish = (error) => {
            if (settled) return;
            settled = true;
            clearInterval(pollTimer);
            clearTimeout(timeoutTimer);
            error ? reject(error) : resolve(window.YT);
        };

        // Hormati callback yang mungkin sudah dipasang skrip lain; jangan menimpanya begitu saja.
        const previous = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof previous === 'function') {
                try { previous(); } catch (e) { console.warn('[lesson-video] callback lama gagal', e); }
            }
            if (apiReady()) finish();
        };

        // Cadangan bila callback tertimpa pihak lain: periksa `YT.Player` secara berkala.
        pollTimer = setInterval(() => { if (apiReady()) finish(); }, API_POLL_MS);
        timeoutTimer = setTimeout(() => finish(new Error('YouTube IFrame API tidak termuat')), API_TIMEOUT_MS);

        if (!document.querySelector(`script[src="${API_SRC}"]`)) {
            const tag = document.createElement('script');
            tag.src = API_SRC;
            tag.async = true;
            tag.onerror = () => finish(new Error('YouTube IFrame API gagal dimuat'));
            document.head.appendChild(tag);
        }
    });

    // Gagal memuat tidak boleh "mengunci" percobaan berikutnya.
    apiPromise.catch(() => { apiPromise = null; });

    return apiPromise;
}

function lessonVideo({ videoId = '' } = {}) {
    // Objek pemutar disimpan di closure, bukan di state reaktif Alpine (proxy Alpine bisa merusak objek pihak ketiga).
    let player = null;
    let destroyed = false;

    const showError = (message) => {
        window.dispatchEvent(new CustomEvent('lesson-video-error', { detail: { message } }));
    };

    return {
        // Video unggahan/placeholder tidak dipantau: tombol langsung aktif (perilaku lama tidak diubah).
        canComplete: !videoId,

        init() {
            if (!videoId) return;

            loadYouTubeApi()
                .then((YT) => {
                    if (destroyed) return;

                    const iframe = document.getElementById('youtube-player');
                    if (!iframe) {
                        console.warn('[lesson-video] iframe #youtube-player tidak ditemukan');
                        return;
                    }

                    player = new YT.Player(iframe, {
                        events: {
                            onStateChange: (event) => {
                                if (destroyed) return;
                                if (event.data === YT.PlayerState.ENDED) this.canComplete = true;
                            },
                            onError: (event) => {
                                if (destroyed) return;
                                const code = Number(event.data);
                                console.warn('[lesson-video] YouTube error code', code);
                                showError(ERROR_MESSAGES[code] ?? ERROR_FALLBACK);
                            },
                        },
                    });
                })
                .catch((error) => {
                    // Pemblokir iklan/jaringan: tombol tetap terkunci seperti sebelumnya, tetapi sebabnya tercatat.
                    console.warn('[lesson-video]', error?.message ?? error);
                });
        },

        // Alpine memanggil destroy() saat elemen dilepas dari DOM.
        destroy() {
            destroyed = true;
            if (player && typeof player.destroy === 'function') {
                try { player.destroy(); } catch (e) { /* iframe sudah hilang */ }
            }
            player = null;
        },
    };
}

// Daftarkan di dua jalur (lihat pdf-viewer.js): langsung bila Alpine sudah ada, atau lewat 'alpine:init'.
let registered = false;
const register = () => {
    if (registered || !window.Alpine) return;
    registered = true;
    window.Alpine.data('lessonVideo', lessonVideo);
};

document.addEventListener('alpine:init', register);
register();
