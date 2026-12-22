<?php

namespace Tests\Unit\Fms;

use App\Models\FmsOutbox;
use App\Services\Fms\FmsClient;
use App\Services\Fms\FmsSendResult;
use App\Services\Fms\FmsTargetHold;
use App\Services\Fms\FmsTargetHoldInfo;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * L-7c (U-38 = YA): predikat FmsSendResult::isTargetConfigProblem() (404, 405, dan 3xx untuk jenis FAILED), saling lepasnya dengan
 * isAuthProblem(), klasifikasi FmsClient::interpret() yang TIDAK berubah, dan penurunan sebab penahanan dari status HTTP
 * (FmsTargetHold::causeFor). Tanpa database dan tanpa jaringan.
 */
class FmsTargetConfigProblemTest extends TestCase
{
    private function failed(?int $status, ?string $reason = null): FmsSendResult
    {
        return new FmsSendResult(FmsSendResult::FAILED, $status, $reason, null, null, 'HTTP '.$status);
    }

    private function response(int $status, array $body = [], array $headers = []): Response
    {
        return new Response(new PsrResponse($status, $headers, $body === [] ? '' : json_encode($body)));
    }

    /** @return array<string, array{0: int}> */
    public static function urlStatuses(): array
    {
        return [
            '404' => [404],
            '405' => [405],
            '300' => [300],
            '301' => [301],
            '302' => [302],
            '303' => [303],
            '304' => [304],
            '305' => [305],
            '307' => [307],
            '308' => [308],
            '399 batas atas 3xx' => [399],
        ];
    }

    /** @return array<string, array{0: int}> */
    public static function notUrlStatuses(): array
    {
        return [
            '200' => [200],
            '201' => [201],
            '299 batas bawah sebelum 3xx' => [299],
            '400 batas atas sesudah 3xx' => [400],
            '401' => [401],
            '403' => [403],
            '406' => [406],
            '408' => [408],
            '409' => [409],
            '410' => [410],
            '413' => [413],
            '421' => [421],
            '422' => [422],
            '429' => [429],
            '451' => [451],
            '500' => [500],
            '503' => [503],
        ];
    }

    #[DataProvider('urlStatuses')]
    public function test_predikat_benar_untuk_404_405_dan_semua_3xx_pada_jenis_failed(int $status): void
    {
        $result = $this->failed($status);

        $this->assertTrue($result->isTargetConfigProblem(), (string) $status);
        $this->assertFalse($result->isAuthProblem(), 'saling lepas dengan masalah kredensial');
        $this->assertTrue($result->isHoldTrigger(), 'pemicu penahanan = isAuthProblem() || isTargetConfigProblem()');
    }

    #[DataProvider('notUrlStatuses')]
    public function test_predikat_salah_untuk_status_lain(int $status): void
    {
        $this->assertFalse($this->failed($status)->isTargetConfigProblem(), (string) $status);
    }

    #[DataProvider('urlStatuses')]
    public function test_predikat_salah_untuk_jenis_selain_failed_walau_statusnya_sama(int $status): void
    {
        foreach ([FmsSendResult::RETRY, FmsSendResult::REJECTED, FmsSendResult::SENT, FmsSendResult::UNCONFIRMED] as $kind) {
            $result = new FmsSendResult($kind, $status);

            $this->assertFalse($result->isTargetConfigProblem(), "{$kind} {$status}");
            $this->assertFalse($result->isHoldTrigger(), "{$kind} {$status}");
        }
    }

    public function test_predikat_salah_tanpa_status_http_timeout_dan_koneksi_gagal(): void
    {
        $this->assertFalse($this->failed(null)->isTargetConfigProblem());
        $this->assertFalse((new FmsSendResult(FmsSendResult::RETRY, null, null, null, null, 'timeout'))->isTargetConfigProblem());
        $this->assertFalse((new FmsSendResult(FmsSendResult::RETRY, null, null, null, null, 'timeout'))->isHoldTrigger());
    }

    public function test_masalah_kredensial_tetap_seperti_l7b_dan_tidak_menjadi_masalah_url(): void
    {
        foreach ([401, 403] as $status) {
            $result = $this->failed($status, 'AUTH_FAILED');

            $this->assertTrue($result->isAuthProblem(), (string) $status);
            $this->assertFalse($result->isTargetConfigProblem(), (string) $status);
            $this->assertTrue($result->isHoldTrigger(), (string) $status);
        }

        // 401 yang dapat pulih bukan kredensial salah dan bukan URL salah: RETRY, bukan pemicu penahanan.
        foreach (['TIMESTAMP_SKEW', 'NONCE_REPLAYED'] as $code) {
            $result = FmsClient::interpret($this->response(401, ['error' => ['code' => $code]]));

            $this->assertSame(FmsSendResult::RETRY, $result->kind, $code);
            $this->assertFalse($result->isAuthProblem(), $code);
            $this->assertFalse($result->isTargetConfigProblem(), $code);
            $this->assertFalse($result->isHoldTrigger(), $code);
        }
    }

    #[DataProvider('urlStatuses')]
    public function test_klasifikasi_klien_tidak_berubah_dan_predikat_benar_pada_respons_nyata(int $status): void
    {
        $result = FmsClient::interpret($this->response($status, [], $status >= 300 && $status < 400 ? ['Location' => 'https://lain.example.test/x'] : []));

        $this->assertSame(FmsSendResult::FAILED, $result->kind, 'FmsClient tetap mengklasifikasi 404/405/3xx sebagai FAILED (tanpa retry)');
        $this->assertSame($status, $result->httpStatus);
        $this->assertTrue($result->isTargetConfigProblem());
        $this->assertFalse($result->isAuthProblem(), 'isAuthProblem() tidak berubah');
        $this->assertStringNotContainsString('lain.example.test', (string) $result->error, 'Location tidak pernah disimpan');
        $this->assertSame('HTTP '.$status, $result->error);
    }

    public function test_respons_400_410_413_422_dan_409_tidak_menjadi_masalah_url(): void
    {
        $cases = [
            [400, ['error' => ['code' => 'IDEMPOTENCY_KEY_INVALID']], FmsSendResult::FAILED],
            [410, [], FmsSendResult::FAILED],
            [413, ['error' => ['code' => 'PAYLOAD_TOO_LARGE']], FmsSendResult::FAILED],
            [422, ['error' => ['code' => 'VALIDATION_FAILED', 'reason' => 'PERIOD_CLOSED']], FmsSendResult::REJECTED],
            [409, ['error' => ['code' => 'LMS_TRANSACTION_CONFLICT']], FmsSendResult::REJECTED],
            [409, ['error' => ['code' => 'IDEMPOTENCY_IN_PROGRESS']], FmsSendResult::RETRY],
            [429, [], FmsSendResult::RETRY],
            [500, [], FmsSendResult::RETRY],
            [503, [], FmsSendResult::RETRY],
        ];

        foreach ($cases as [$status, $body, $kind]) {
            $result = FmsClient::interpret($this->response($status, $body));

            $this->assertSame($kind, $result->kind, (string) $status);
            $this->assertFalse($result->isTargetConfigProblem(), (string) $status);
            $this->assertFalse($result->isHoldTrigger(), (string) $status);
        }
    }

    public function test_404_dengan_kode_galat_fms_tetap_dihitung_masalah_url(): void
    {
        $result = FmsClient::interpret($this->response(404, ['error' => ['code' => 'NOT_FOUND']]));

        $this->assertSame('NOT_FOUND', $result->reason, 'klien tetap menyimpan kode tersaring (U-48: 404 ber-kode tetap dihitung)');
        $this->assertTrue($result->isTargetConfigProblem());
    }

    // ------------------------------------------------------------------------------------------------------------ sebab

    /** @return array<string, array{0: ?int, 1: string}> */
    public static function causes(): array
    {
        return [
            '401' => [401, FmsTargetHold::CAUSE_CREDENTIAL],
            '403' => [403, FmsTargetHold::CAUSE_CREDENTIAL],
            'status kosong (penanda L-7b lama)' => [null, FmsTargetHold::CAUSE_CREDENTIAL],
            '404' => [404, FmsTargetHold::CAUSE_URL],
            '405' => [405, FmsTargetHold::CAUSE_URL],
            '300' => [300, FmsTargetHold::CAUSE_URL],
            '301' => [301, FmsTargetHold::CAUSE_URL],
            '302' => [302, FmsTargetHold::CAUSE_URL],
            '308' => [308, FmsTargetHold::CAUSE_URL],
            '399' => [399, FmsTargetHold::CAUSE_URL],
            '400 bukan sebab URL' => [400, FmsTargetHold::CAUSE_CREDENTIAL],
            '299 bukan sebab URL' => [299, FmsTargetHold::CAUSE_CREDENTIAL],
        ];
    }

    #[DataProvider('causes')]
    public function test_sebab_penahanan_diturunkan_dari_status_http_baris_penanda(?int $status, string $cause): void
    {
        $this->assertSame($cause, FmsTargetHold::causeFor($status));
        $this->assertSame($cause, FmsTargetHold::causeOf(new FmsOutbox(['last_http_status' => $status])));
    }

    public function test_baris_tanpa_atribut_status_dibaca_kredensial(): void
    {
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, FmsTargetHold::causeOf(new FmsOutbox));
    }

    public function test_kode_dan_label_sebab_tetap(): void
    {
        $this->assertSame('KREDENSIAL_DITOLAK', FmsTargetHold::codeFor(FmsTargetHold::CAUSE_CREDENTIAL));
        $this->assertSame('URL_TARGET_SALAH', FmsTargetHold::codeFor(FmsTargetHold::CAUSE_URL));
        $this->assertSame('KREDENSIAL_DITOLAK', FmsTargetHold::codeFor('tidak-dikenal'), 'sebab tak dikenal jatuh ke kredensial');
        $this->assertSame('Kredensial ditolak FMS', FmsTargetHold::labelFor(FmsTargetHold::CAUSE_CREDENTIAL));
        $this->assertSame('URL target tidak ditemukan atau ditolak FMS', FmsTargetHold::labelFor(FmsTargetHold::CAUSE_URL));
    }

    public function test_teks_dihentikan_sebab_kredensial_persis_seperti_l7b_dan_sebab_url_memakai_teks_buatan_lms(): void
    {
        $this->assertSame(
            'kredensial ditolak FMS (HTTP 401): target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi; sisa baris tidak dikirim',
            FmsTargetHold::haltedText(FmsTargetHold::CAUSE_CREDENTIAL, 401, true),
        );
        $this->assertSame(
            'kredensial ditolak FMS (HTTP 403): sisa baris target ini tidak dikirim pada eksekusi ini',
            FmsTargetHold::haltedText(FmsTargetHold::CAUSE_CREDENTIAL, 403, false),
        );
        $this->assertSame(
            'URL target tidak ditemukan atau ditolak FMS (HTTP 404): target ditahan sampai URL, Key ID, atau rahasia berubah atau baris penanda dicoba lagi; sisa baris tidak dikirim',
            FmsTargetHold::haltedText(FmsTargetHold::CAUSE_URL, 404, true),
        );
        $this->assertSame(
            'URL target tidak ditemukan atau ditolak FMS (HTTP 302): sisa baris target ini tidak dikirim pada eksekusi ini',
            FmsTargetHold::haltedText(FmsTargetHold::CAUSE_URL, 302, false),
        );
    }

    public function test_catatan_baris_sebab_kredensial_persis_seperti_l7b_dan_sebab_url_tanpa_kode_reason(): void
    {
        $this->assertSame(
            'FMS menolak permintaan (HTTP 401, AUTH_FAILED; kredensial ditolak). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.'.FmsTargetHold::NOTE_SENTENCE,
            FmsTargetHold::failureNote(FmsTargetHold::CAUSE_CREDENTIAL, 401, 'AUTH_FAILED', true),
            'catatan penanda sebab kredensial menyebut "kredensial ditolak" (L-7c) dan tetap memuat awalan lama',
        );
        $this->assertSame(
            'FMS menolak permintaan (HTTP 403; kredensial ditolak). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.'.FmsTargetHold::NOTE_SENTENCE,
            FmsTargetHold::failureNote(FmsTargetHold::CAUSE_CREDENTIAL, 403, null, true),
        );
        $this->assertSame(
            'FMS menolak permintaan (HTTP 401). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.',
            FmsTargetHold::failureNote(FmsTargetHold::CAUSE_CREDENTIAL, 401, null, false),
            'skema lama (bukan penanda): persis seperti L-7b',
        );
        $this->assertSame(
            'FMS menolak permintaan (HTTP 400). Berhenti sampai diperbaiki: periksa URL, Key ID, dan rahasia target di .env.',
            FmsTargetHold::failureNote(FmsTargetHold::CAUSE_CREDENTIAL, 400, null, false),
            'gagal biasa (bukan penanda) tidak berubah dan tidak memuat kalimat penahanan',
        );

        $url = FmsTargetHold::failureNote(FmsTargetHold::CAUSE_URL, 404, 'NOT_FOUND', true);
        $this->assertStringStartsWith('URL target tidak ditemukan atau ditolak FMS (HTTP 404).', $url);
        $this->assertStringEndsWith(FmsTargetHold::NOTE_SENTENCE, $url, 'kalimat penahanan yang sama, supaya stripNote() tetap bekerja');
        $this->assertStringNotContainsString('NOT_FOUND', $url, 'kode reason dari URL yang salah tidak ditampilkan');
        $this->assertStringNotContainsString('ditahan', (string) FmsTargetHold::stripNote($url), 'stripNote membuang kalimat penahanan dari catatan sebab URL');
        $this->assertStringContainsString('HTTP 404', (string) FmsTargetHold::stripNote($url), 'sisa catatan penolakan tetap ada');

        $redirect = FmsTargetHold::failureNote(FmsTargetHold::CAUSE_URL, 301, null, true);
        $this->assertStringContainsString('HTTP 301; redirect tidak diikuti', $redirect);
        $this->assertStringNotContainsString('redirect', FmsTargetHold::failureNote(FmsTargetHold::CAUSE_URL, 404, null, true));
    }

    public function test_info_penahanan_menjelaskan_sebab_tanpa_kode_reason_untuk_url(): void
    {
        $credential = new FmsTargetHoldInfo('staging', 5, 401, 'AUTH_FAILED', null, 3);
        $url = new FmsTargetHoldInfo('staging', 5, 404, 'NOT_FOUND', null, 3, 1, FmsTargetHold::CAUSE_URL);
        $mixed = new FmsTargetHoldInfo('staging', 5, 404, null, null, 3, 2, FmsTargetHold::CAUSE_URL, [FmsTargetHold::CAUSE_URL, FmsTargetHold::CAUSE_CREDENTIAL]);

        $this->assertSame('HTTP 401 AUTH_FAILED', $credential->describe(), 'teks kredensial L-7b tidak berubah');
        $this->assertSame(FmsTargetHold::CAUSE_CREDENTIAL, $credential->cause, 'pembuat lama tanpa argumen sebab tetap sah: dibaca kredensial');
        $this->assertSame([FmsTargetHold::CAUSE_CREDENTIAL], $credential->allCauses());
        $this->assertFalse($credential->mixedCauses());
        $this->assertSame('', $credential->mixedNote());

        $this->assertSame('HTTP 404', $url->describe(), 'sebab URL: status HTTP saja, kode reason tidak ditampilkan');
        $this->assertFalse($url->mixedCauses());

        $this->assertTrue($mixed->mixedCauses());
        $this->assertSame([FmsTargetHold::CAUSE_URL, FmsTargetHold::CAUSE_CREDENTIAL], $mixed->allCauses());
        $this->assertStringContainsString('sebab berbeda (kredensial dan URL target)', $mixed->mixedNote());
    }
}
