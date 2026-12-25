<?php

namespace App\Policies;

use App\Models\Anggota;
use App\Models\Koleksi;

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

    public function readDigital(mixed $actor, Koleksi $koleksi): bool
    {
        if ($koleksi->jenis_koleksi !== 'buku_digital' || ! $actor instanceof Anggota || ! $actor->isAktif()) {
            return false;
        }

        return $actor->isMahasiswa() || $actor->isDosen() || $actor->isPetugas();
    }

    public function downloadDigital(mixed $actor, Koleksi $koleksi): bool
    {
        if ($koleksi->jenis_koleksi !== 'buku_digital' || ! $actor instanceof Anggota || ! $actor->isAktif()) {
            return false;
        }

        return $actor->isMahasiswa() || $actor->isDosen();
    }

    private function isPetugasAktif(mixed $actor): bool
    {
        return $actor instanceof Anggota
            && $actor->isAktif()
            && $actor->isPetugas();
    }
}
