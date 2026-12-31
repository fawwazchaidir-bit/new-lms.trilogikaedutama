<?php

namespace Tests\Feature\Fms\Concerns;

use App\Models\User;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mime\Email;

/**
 * L-8 email: pembantu tes yang melihat email SEBAGAI SAMPAI ke transport uji (pesan MIME nyata), bukan hanya notifikasi yang dicatat
 * Notification::fake(). Dipakai bersama MembuatBarisEmailKwitansi (transport uji dan $emailTerkirim).
 */
trait MengamatiEmailPembeli
{
    /** Pakai pipeline notifikasi SUNGGUHAN (antrean sync) supaya email lama pun sampai ke transport uji. */
    protected function pipelineSungguhan(): void
    {
        Notification::swap(new ChannelManager($this->app));
    }

    /** @return list<Email> email yang sampai ke transport uji dengan $pembeli sebagai penerima */
    protected function emailUntuk(User $pembeli): array
    {
        return array_values(array_filter(
            $this->emailTerkirim,
            fn (Email $email) => in_array($pembeli->email, array_map(fn ($alamat) => $alamat->getAddress(), $email->getTo()), true),
        ));
    }

    /** @return list<string> subjek email yang sampai ke $pembeli, berurutan */
    protected function subjekUntuk(User $pembeli): array
    {
        return array_map(fn (Email $email) => (string) $email->getSubject(), $this->emailUntuk($pembeli));
    }

    /** @return list<string> subjek yang cocok (mengandung $potongan) dari daftar subjek */
    protected function subjekMemuat(array $subjek, string $potongan): array
    {
        return array_values(array_filter($subjek, fn (string $s) => str_contains($s, $potongan)));
    }
}
