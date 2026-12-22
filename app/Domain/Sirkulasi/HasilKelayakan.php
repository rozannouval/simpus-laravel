<?php

declare(strict_types=1);

namespace App\Domain\Sirkulasi;

final readonly class HasilKelayakan
{
    /**
     * @param  list<string>  $alasan
     */
    public function __construct(
        public bool $diizinkan,
        public array $alasan = [],
    ) {}

    public static function izinkan(): self
    {
        return new self(true, []);
    }

    /**
     * @param  list<string>  $alasan
     */
    public static function tolak(array $alasan): self
    {
        return new self(false, $alasan);
    }
}
