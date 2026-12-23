<?php

namespace App\Policies;

use App\Models\Koleksi;
use App\Models\PenggunaInternal;

class KoleksiPolicy
{
    public function viewAny(mixed $actor): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function view(mixed $actor, Koleksi $koleksi): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function create(mixed $actor): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function update(mixed $actor, Koleksi $koleksi): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function delete(mixed $actor, Koleksi $koleksi): bool
    {
        return $this->isPetugasAktif($actor);
    }

    private function isPetugasAktif(mixed $actor): bool
    {
        return $actor instanceof PenggunaInternal
            && $actor->isAktif()
            && $actor->isPetugas();
    }
}
