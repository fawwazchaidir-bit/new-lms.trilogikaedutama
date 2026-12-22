<?php

namespace App\Services;

use App\Models\AlumniCode;
use App\Models\Certificate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Paket E (E13): kode potongan alumni untuk program BNSP di web utama.
 *
 *  - issueFor(): dibuat SEKALI per pengguna per kursus saat sertifikat terbit (kunci unik user+kursus), hanya bila kursus
 *    punya potongan alumni (alumni_discount_percent 1..50). Idempoten dan aman bila dua proses terbit bersamaan.
 *  - validate(): hanya status, persen, masa berlaku, dan nama program; tanpa data pribadi.
 *  - redeem(): idempoten untuk referensi pesanan yang sama; kode yang sudah dipakai ditolak untuk referensi lain.
 *
 * Kode acak dari random_int (bukan dari data peserta/kursus), alfabet tanpa karakter yang mudah tertukar, sehingga tidak bisa ditebak.
 */
class AlumniCodeService
{
    public const PREFIX = 'ALM-';

    /** Pelaku penukaran lewat API checkout web utama; halaman admin memakai "admin:{id pengguna}". */
    public const REDEEMED_BY_API = 'api';

    /** Tanpa 0/O/1/I/L: kode sering diketik ulang dari layar. 31 karakter ^ 8 = ±8,5 x 10^11 kemungkinan. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const LENGTH = 8;

    public function issueFor(Certificate $certificate): ?AlumniCode
    {
        if ($certificate->status !== 'published') {
            return null;
        }

        $course = $certificate->course()->first();
        $percent = (int) ($course?->alumni_discount_percent ?? 0);

        if (! $course || $percent < 1 || $percent > 50) {
            return null;
        }

        $existing = AlumniCode::where('user_id', $certificate->user_id)->where('course_id', $certificate->course_id)->first();

        if ($existing) {
            return $existing;
        }

        $days = max(1, (int) config('program_pages.alumni_code_valid_days', 90));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                return AlumniCode::create([
                    'user_id' => $certificate->user_id,
                    'course_id' => $certificate->course_id,
                    'code' => $this->randomCode(),
                    'percent' => $percent,
                    'expires_at' => now()->addDays($days),
                ]);
            } catch (UniqueConstraintViolationException) {
                // Tabrakan kode (sangat jarang) atau proses lain sudah membuat kode pengguna ini: baca ulang.
                $created = AlumniCode::where('user_id', $certificate->user_id)->where('course_id', $certificate->course_id)->first();

                if ($created) {
                    return $created;
                }
            }
        }

        Log::warning('alumni_code.issue_failed', ['certificate_id' => $certificate->id]);

        return null;
    }

    /** Huruf besar, tanpa spasi. */
    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
    }

    /**
     * @return array{valid: bool, status: string, percent: ?int, expires_at: ?string, program: ?string}
     *         status: valid | redeemed | expired | not_found. Tidak memuat data pribadi.
     */
    public function validate(string $code): array
    {
        $row = AlumniCode::with('course:id,title')->where('code', self::normalize($code))->first();

        if (! $row) {
            return ['valid' => false, 'status' => 'not_found', 'percent' => null, 'expires_at' => null, 'program' => null];
        }

        $status = $row->status();

        return [
            'valid' => $status === AlumniCode::STATUS_VALID,
            'status' => $status,
            'percent' => $row->percent,
            'expires_at' => $row->expires_at->toIso8601String(),
            'program' => $row->course?->title,
        ];
    }

    /**
     * Tandai kode dipakai untuk pesanan web utama $reference. $by = siapa yang menandai ("api" atau "admin:{id}"), disimpan di
     * `redeemed_by` dan dicatat di log bersama id kode dan referensi pesanan (jejak audit; tanpa data pribadi dan tanpa kode itu sendiri).
     *
     * @return array{ok: bool, status: string, percent: ?int, expires_at: ?string, program: ?string, repeated: bool}
     *         status: redeemed | already_redeemed | expired | not_found. `repeated` = referensi yang sama sudah memakainya (idempoten).
     */
    public function redeem(string $code, string $reference, string $by = self::REDEEMED_BY_API): array
    {
        $reference = trim($reference);
        $by = mb_substr(trim($by), 0, 60);
        $codeId = null;

        $result = DB::transaction(function () use ($code, $reference, $by, &$codeId) {
            $row = AlumniCode::with('course:id,title')->where('code', self::normalize($code))->lockForUpdate()->first();

            if (! $row) {
                return $this->result(null, false, 'not_found', false);
            }

            $codeId = $row->getKey();

            if ($row->redeemed_at !== null) {
                $same = hash_equals((string) $row->redeemed_ref, $reference);

                return $this->result($row, $same, $same ? 'redeemed' : 'already_redeemed', $same);
            }

            if ($row->expires_at->lte(now())) {
                return $this->result($row, false, 'expired', false);
            }

            $row->forceFill(['redeemed_at' => now(), 'redeemed_ref' => $reference, 'redeemed_by' => $by])->save();

            return $this->result($row, true, 'redeemed', false);
        });

        // Jejak audit setiap percobaan penukaran (juga yang ditolak): id kode, referensi pesanan, pelaku, dan hasilnya.
        Log::info('alumni_code.redeem', ['alumni_code_id' => $codeId, 'reference' => $reference, 'by' => $by, 'status' => $result['status'], 'repeated' => $result['repeated']]);

        return $result;
    }

    private function result(?AlumniCode $row, bool $ok, string $status, bool $repeated): array
    {
        return [
            'ok' => $ok,
            'status' => $status,
            'percent' => $row?->percent,
            'expires_at' => $row?->expires_at->toIso8601String(),
            'program' => $row?->course?->title,
            'repeated' => $repeated,
        ];
    }

    private function randomCode(): string
    {
        $code = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return self::PREFIX.$code;
    }
}
