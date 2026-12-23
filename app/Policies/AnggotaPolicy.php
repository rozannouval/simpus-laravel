<?php

namespace App\Policies;

use App\Models\Anggota;

class AnggotaPolicy
{
    public function viewAny(mixed $actor): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function view(mixed $actor, Anggota $anggota): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function update(mixed $actor, Anggota $anggota): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function deactivate(mixed $actor, Anggota $anggota): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function activate(mixed $actor, Anggota $anggota): bool
    {
        return $this->isPetugasAktif($actor);
    }

    public function delete(mixed $actor, Anggota $anggota): bool
    {
        return false;
    }

    public function forceDelete(mixed $actor, Anggota $anggota): bool
    {
        return false;
    }

    private function isPetugasAktif(mixed $actor): bool
    {
        return $actor instanceof Anggota
            && $actor->isAktif()
            && $actor->isPetugas();
    }
}
