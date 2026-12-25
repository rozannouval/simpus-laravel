<?php

namespace App\Policies;

use App\Models\Anggota;
use App\Models\Peminjaman;

class PeminjamanPolicy
{
    public function view(mixed $actor, Peminjaman $peminjaman): bool
    {
        if (! $actor instanceof Anggota || ! $actor->isAktif()) {
            return false;
        }

        return $peminjaman->id_anggota === $actor->id_anggota || $actor->isInternal();
    }

    public function createManual(mixed $actor): bool
    {
        return $actor instanceof Anggota && $actor->isAktif() && $actor->isPetugas();
    }

    public function return(mixed $actor, Peminjaman $peminjaman): bool
    {
        return $actor instanceof Anggota && $actor->isAktif() && $actor->isPetugas();
    }

    public function payFine(mixed $actor, Peminjaman $peminjaman): bool
    {
        return $actor instanceof Anggota && $actor->isAktif() && $actor->isPetugas();
    }

    public function extend(mixed $actor, Peminjaman $peminjaman): bool
    {
        return $actor instanceof Anggota
            && $actor->isAktif()
            && $actor->bolehMeminjam()
            && $peminjaman->id_anggota === $actor->id_anggota;
    }
}
