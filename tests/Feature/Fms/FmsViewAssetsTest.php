<?php

namespace Tests\Feature\Fms;

use Tests\TestCase;

/**
 * L-7 (tinjauan F5): hosting cPanel tanpa Node memakai public/build yang DI-COMMIT (job build-check di CI hanya memperingatkan).
 * Kelas Tailwind yang dipakai view halaman Outbox FMS tetapi tidak ada di CSS terkompilasi tidak berlaku di produksi (mis. jarak
 * antar bagian hilang). Tes ini menegaskan setiap kelas statis pada kedua view ada di CSS terkompilasi; kelas baru yang belum
 * dibangun akan gagal di sini lebih dulu, sebelum terlihat rusak di produksi. Tidak membaca jaringan dan tidak memakai database.
 */
class FmsViewAssetsTest extends TestCase
{
    private const VIEWS = [
        'resources/views/livewire/admin/fms-outbox.blade.php',
        'resources/views/livewire/admin/fms-outbox-detail.blade.php',
    ];

    public function test_kelas_tailwind_pada_view_outbox_ada_di_css_terkompilasi_yang_di_commit(): void
    {
        $files = glob(base_path('public/build/assets/app-*.css')) ?: [];
        $this->assertNotEmpty($files, 'public/build/assets/app-*.css tidak ditemukan');
        $css = (string) file_get_contents($files[0]);

        $missing = [];

        foreach (self::VIEWS as $view) {
            preg_match_all('/class="([^"]*)"/', (string) file_get_contents(base_path($view)), $attributes);

            foreach ($attributes[1] as $attribute) {
                foreach (preg_split('/\s+/', trim($attribute)) ?: [] as $token) {
                    // Hanya kelas statis: token dengan ekspresi Blade/PHP ({{ }}, $, ?, kutip) bukan kelas utilitas.
                    if ($token === '' || preg_match('/^[a-z0-9:\/\[\]\.%_-]+$/i', $token) !== 1 || preg_match('/[a-z]/i', $token) !== 1) {
                        continue;
                    }

                    if (! str_contains($css, '.'.preg_replace('/([^a-zA-Z0-9_-])/', '\\\\$1', $token))) {
                        $missing[$view][] = $token;
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'kelas yang tidak ada di public/build (bangun ulang aset atau pakai kelas yang sudah ada)');
    }
}
