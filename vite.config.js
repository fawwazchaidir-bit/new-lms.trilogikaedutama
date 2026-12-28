import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/pdf-viewer.js', 'resources/js/certificate-validate.js', 'resources/js/lesson-video.js', 'resources/js/program-page.js', 'resources/js/tracking.js', 'resources/css/admin-editor.css', 'resources/js/admin-editor.js'],
            refresh: true,
        }),
    ],
    build: {
        // Chunk PDF.js (±470 kB mentah, ±140 kB gzip) memang besar, tetapi hanya dimuat pada halaman lesson dokumen.
        chunkSizeWarningLimit: 700,
        rollupOptions: {
            output: {
                // Worker PDF.js berekstensi .mjs. Apache/cPanel lama bisa menyajikan .mjs dengan MIME salah
                // (module worker gagal dimuat), jadi keluarkan sebagai .js yang pasti dikenali server.
                assetFileNames: (assetInfo) => {
                    const name = assetInfo.names?.[0] ?? assetInfo.name ?? '';
                    return name.endsWith('.mjs') ? 'assets/[name]-[hash].js' : 'assets/[name]-[hash][extname]';
                },
            },
        },
    },
});
