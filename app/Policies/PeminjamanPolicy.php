<?php

namespace App\Policies;

use App\Models\Anggota;
use App\Models\Peminjaman;
use App\Models\PenggunaInternal;

class PeminjamanPolicy
{
    public function view(mixed $actor, Peminjaman $peminjaman): bool
    {
        if ($actor instanceof Anggota) {
            return $actor->isAktif() && $peminjaman->id_anggota === $actor->id_anggota;
        }

        if ($actor instanceof PenggunaInternal) {
            return $actor->isAktif() && ($actor->isPetugas() || $actor->isPimpinan());
        }

        return false;
    }
}
