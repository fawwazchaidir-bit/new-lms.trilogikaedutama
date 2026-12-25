<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-6: satu-satunya perilaku item_details bundle yang SENGAJA berbeda dari aturan lama. Aturan lama pada harga bundle
 * yang sangat kecil terhadap jumlah kursus (mis. Rp 3 untuk 5 kursus) menghasilkan [-1, 1, 1, 1, 1]: harga negatif
 * ditolak Snap. Sekarang memakai pembagian lantai dengan sisa ke item pertama. Harga biasa tidak berubah
 * (lihat BundleItemDetailsCharacterizationTest).
 */
class BundleItemDetailsSmallTotalTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    public function test_harga_bundle_sangat_kecil_tidak_pernah_menghasilkan_item_negatif(): void
    {
        Notification::fake();
        $this->setUpMidtransKeys();
        $this->fakeSnap();
        $buyer = $this->makeUser('student');
        $bundle = Bundle::create(['title' => 'Paket Kecil', 'slug' => 'paket-kecil', 'price' => 3, 'is_active' => true]);
        $bundle->courses()->attach(collect(range(1, 5))->map(fn () => $this->makeCourse()->id)->all());

        app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));

        $prices = array_column($this->snapCalls[0]['item_details'], 'price');
        $this->assertSame([3, 0, 0, 0, 0], $prices);
        $this->assertSame(3, array_sum($prices));
        $this->assertGreaterThanOrEqual(0, min($prices));
    }
}
