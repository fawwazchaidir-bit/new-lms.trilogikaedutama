<?php

namespace Tests\Feature;

use App\Models\Bundle;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\ConfiguresMidtransForTests;
use Tests\Feature\Security\BuildsLmsFixtures;
use Tests\TestCase;

/**
 * L-6: tes karakterisasi item_details Snap untuk bundle (CheckoutService::findOrCreateBundleTransaction).
 *
 * Ditulis SEBELUM pembagian harga dipindah ke fungsi bersama (App\Support\BundleSplitter) dan harus hijau sebelum
 * maupun sesudah pemindahan: aturan lamanya "tiap item (int) round(harga / n) pada nilai MENTAH, selisih terhadap (int) harga
 * ditambahkan ke item pertama" tidak boleh berubah untuk harga biasa. Satu-satunya perilaku baru (harga sangat kecil tidak
 * lagi menghasilkan item negatif) dijaga terpisah di BundleItemDetailsSmallTotalTest dan BundleSplitterTest.
 */
class BundleItemDetailsCharacterizationTest extends TestCase
{
    use BuildsLmsFixtures;
    use ConfiguresMidtransForTests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->setUpMidtransKeys();
        $this->fakeSnap();
    }

    /** @return array<string, array{0: string|int, 1: int, 2: list<int>}> harga bundle, jumlah kursus, harga item yang diharapkan */
    public static function pembagianLama(): array
    {
        return [
            'satu kursus, harga bulat' => [150000, 1, [150000]],
            'tiga kursus, habis dibagi' => [300000, 3, [100000, 100000, 100000]],
            'tiga kursus, tidak habis dibagi (sisa ke item pertama)' => [100000, 3, [33334, 33333, 33333]],
            'dua kursus, pembulatan ke atas melebihi total (selisih negatif ke item pertama)' => [200001, 2, [100000, 100001]],
            'tiga kursus, harga berpecahan .50' => ['100000.50', 3, [33332, 33334, 33334]],
            'satu kursus, harga berpecahan .50 (ditagih terpotong)' => ['99999.50', 1, [99999]],
            'dua kursus, harga berpecahan .75 (pembulatan ke bawah)' => ['100000.75', 2, [50000, 50000]],
            'empat kursus, harga berpecahan .25 (selisih negatif ke item pertama)' => ['199999.25', 4, [49999, 50000, 50000, 50000]],
        ];
    }

    /** @param  list<int>  $expected */
    #[DataProvider('pembagianLama')]
    public function test_item_details_bundle_mengikuti_aturan_lama(string|int $price, int $count, array $expected): void
    {
        $buyer = $this->makeUser('student');
        $bundle = Bundle::create(['title' => 'Paket Uji', 'slug' => 'paket-uji', 'price' => $price, 'is_active' => true]);
        $bundle->courses()->attach(collect(range(1, $count))->map(fn () => $this->makeCourse()->id)->all());

        $result = app(CheckoutService::class)->findOrCreateBundleTransaction($buyer, $bundle->load('courses'));

        $items = $this->snapCalls[0]['item_details'];
        $this->assertSame($expected, array_column($items, 'price'));
        $this->assertSame((int) $price, array_sum(array_column($items, 'price')), 'jumlah item = (int) harga bundle');
        $this->assertSame($bundle->courses->map(fn ($course) => 'course-'.$course->id)->all(), array_column($items, 'id'));
        $this->assertSame(array_fill(0, $count, 1), array_column($items, 'quantity'));
        $this->assertSame((int) $price, $this->snapCalls[0]['transaction_details']['gross_amount']);
        $this->assertSame($result['transaction']->code, $this->snapCalls[0]['transaction_details']['order_id']);
    }
}
