<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UndanganAktivasiAnggota extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $namaLengkap,
        public readonly string $nimNip,
        public readonly string $tautanAktivasi,
        public readonly int $kedaluwarsaMenit,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Aktivasi Akses Pertama Akun SiMPus STMIK-MI',
        );
    }

    public function content(): Content
    {
        $body = implode("\n\n", [
            "Halo {$this->namaLengkap},",
            "Akun SiMPus Anda dengan NIM/NIP {$this->nimNip} telah didaftarkan.",
            "Silakan atur kata sandi awal Anda melalui tautan berikut (berlaku {$this->kedaluwarsaMenit} menit):\n{$this->tautanAktivasi}",
            'Jika Anda tidak merasa mengajukan akun ini, abaikan pesan ini atau hubungi petugas perpustakaan STMIK-MI.',
        ]);

        return new Content(
            htmlString: nl2br(e($body)),
        );
    }
}
