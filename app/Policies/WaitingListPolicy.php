<?php

namespace App\Policies;

use App\Models\Anggota;
use App\Models\WaitingList;

class WaitingListPolicy
{
    public function view(mixed $actor, WaitingList $waitingList): bool
    {
        if (! $actor instanceof Anggota || ! $actor->isAktif()) {
            return false;
        }

        return $waitingList->id_anggota === $actor->id_anggota || $actor->isInternal();
    }

    public function create(mixed $actor): bool
    {
        return $actor instanceof Anggota && $actor->isAktif() && $actor->bolehMeminjam();
    }

    public function cancel(mixed $actor, WaitingList $waitingList): bool
    {
        if (! $actor instanceof Anggota || ! $actor->isAktif()) {
            return false;
        }

        return $waitingList->id_anggota === $actor->id_anggota || $actor->isPetugas();
    }
}
