<?php

namespace Tests\Feature\Fms\Concerns;

use Closure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * L-8 email: transport email uji yang dikendalikan tes (lewat penutup): merekam pesan MIME nyata (lampiran, subjek, penerima) atau melempar
 * TransportException. Dipakai FakesFmsReceiptPdf::pasangEmailUji() supaya perintah kirim diuji lewat Mailer sungguhan (pembuatan MIME
 * dan lampiran dari memori ikut teruji), bukan Mail::fake().
 */
final class TransportUjiL8 implements TransportInterface
{
    public function __construct(private readonly Closure $handler) {}

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        return ($this->handler)($message, $envelope);
    }

    public function __toString(): string
    {
        return 'uji-l8://';
    }
}
