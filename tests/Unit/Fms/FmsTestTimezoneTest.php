<?php

namespace Tests\Unit\Fms;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * L-7 (tinjauan F-3): tes FMS (L-1 sampai L-7) membekukan waktu dengan Carbon::setTestNow(Carbon::parse('... 03:00:00', 'UTC')) dan
 * mengandaikan zona waktu aplikasi UTC (bawaan config/app.php dan .env.example). Bila .env pengembang memasang
 * APP_TIMEZONE=Asia/Jakarta, nilai dinding UTC tertulis ke kolom berzona aplikasi dan ratusan tes gagal palsu (jatuh tempo meleset
 * tujuh jam), yang dapat menutupi regresi nyata. phpunit.xml mengunci APP_TIMEZONE=UTC (force, seperti API_AUTH_ALLOW_GET); tes ini
 * menjaga kunci itu: ia gagal bila kunci dilepas dan .env memasang APP_TIMEZONE lain.
 */
class FmsTestTimezoneTest extends TestCase
{
    public function test_zona_waktu_aplikasi_pada_tes_terkunci_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', date_default_timezone_get());
        $this->assertSame('UTC', Carbon::now()->timezoneName);
    }
}
