<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Regresi: sintaks Blade yang rusak (mis. "kata@if(...)...@endif") baru ketahuan saat halaman dibuka.
 * Tes ini mengompilasi SEMUA view dan memeriksa hasil PHP-nya.
 */
class BladeViewsCompileTest extends TestCase
{
    public function test_every_blade_view_compiles_to_valid_php(): void
    {
        $broken = [];
        $tmp = tempnam(sys_get_temp_dir(), 'blade');

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($iterator as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            file_put_contents($tmp, Blade::compileString(file_get_contents($file->getPathname())));
            exec('php -l ' . escapeshellarg($tmp) . ' 2>&1', $output, $code);
            if ($code !== 0) {
                $broken[] = str_replace(resource_path('views') . '/', '', $file->getPathname()) . ': ' . trim(implode(' ', $output));
            }
            $output = [];
        }
        @unlink($tmp);

        $this->assertSame([], $broken, "View Blade gagal dikompilasi:\n" . implode("\n", $broken));
    }
}
