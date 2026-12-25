<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

use RuntimeException;

final class PerpanjanganAntreanDitolakException extends RuntimeException
{
    /**
     * @param  list<string>  $alasan
     */
    public function __construct(
        public readonly array $alasan,
    ) {
        parent::__construct($alasan !== [] ? implode(' ', $alasan) : 'Permintaan perpanjangan atau antrean tidak memenuhi syarat.');
    }
}
