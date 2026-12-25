<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NotifikasiSimpusMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  'pengingat_h3'|'terlambat'|'denda'|'buku_tersedia'|'koleksi_baru'  $jenis
     * @param  list<string>  $rincian
     */
    public function __construct(
        public readonly string $jenis,
        public readonly string $kunciDedup,
        public readonly string $referensi,
        public readonly string $subjek,
        public readonly string $namaPenerima,
        public readonly string $pesanUtama,
        public readonly array $rincian = [],
        public readonly bool $modeSimulasi = true,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->modeSimulasi ? '[Simulasi SiMPus] '.$this->subjek : $this->subjek,
        );
    }

    public function content(): Content
    {
        $baris = [
            "Halo {$this->namaPenerima},",
            $this->pesanUtama,
        ];

        if ($this->rincian !== []) {
            $baris[] = implode("\n", array_map(static fn (string $item): string => '- '.$item, $this->rincian));
        }

        if ($this->modeSimulasi) {
            $baris[] = 'Catatan: Pesan ini dikirim melalui kanal simulasi lokal SiMPus STMIK-MI (keputusan kanal produksi D07 masih menunggu pengesahan).';
        }

        $baris[] = 'Mohon abaikan pesan ini bila transaksi terkait sudah diselesaikan, atau hubungi petugas perpustakaan STMIK-MI untuk bantuan.';

        return new Content(
            htmlString: nl2br(e(implode("\n\n", $baris))),
        );
    }
}
