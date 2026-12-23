<?php

declare(strict_types=1);

namespace App\Domain\Qr;

final readonly class HasilParseQr
{
    private function __construct(
        public bool $valid,
        public ?int $idBuku,
        public ?string $kodeResmi,
        public ?string $kodeKesalahan,
        public ?string $pesanKesalahan,
    ) {}

    public static function valid(int $idBuku): self
    {
        return new self(
            valid: true,
            idBuku: $idBuku,
            kodeResmi: 'SIMPUS:BOOK:'.$idBuku,
            kodeKesalahan: null,
            pesanKesalahan: null,
        );
    }

    public static function invalid(string $kodeKesalahan, string $pesanKesalahan): self
    {
        return new self(
            valid: false,
            idBuku: null,
            kodeResmi: null,
            kodeKesalahan: $kodeKesalahan,
            pesanKesalahan: $pesanKesalahan,
        );
    }
}
