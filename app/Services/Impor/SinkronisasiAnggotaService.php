<?php

declare(strict_types=1);

namespace App\Services\Impor;

use App\Domain\Impor\HasilParseImpor;
use App\Domain\Impor\KlasifikasiPratinjauAnggota;
use App\Domain\Impor\KontrakImporAnggota;
use App\Models\Anggota;
use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

final readonly class SinkronisasiAnggotaService
{
    public function __construct(
        private KlasifikasiPratinjauAnggota $klasifikator = new KlasifikasiPratinjauAnggota,
    ) {}

    /**
     * @return array{
     *     baru: list<array<string, mixed>>,
     *     berubah: list<array<string, mixed>>,
     *     tetap: list<array<string, mixed>>,
     *     bermasalah: list<array{row_number: int, nim_nip_mentah: string, email_mentah: string, alasan: list<string>}>,
     *     ringkasan: array{baru: int, berubah: int, tetap: int, bermasalah: int, total: int},
     *     snapshot_hash: string
     * }
     */
    public function buatPratinjauDariDb(HasilParseImpor $parsed): array
    {
        $nims = array_values(array_unique(array_map(
            static fn (array $r): string => $r['nim_nip'],
            $parsed->barisValid,
        )));
        $emails = array_values(array_unique(array_map(
            static fn (array $r): string => $r['email'],
            $parsed->barisValid,
        )));

        $existingModels = $this->ambilAnggotaTerkait($nims, $emails, lockForUpdate: false);
        $existingArrays = $this->formatSnapshot($existingModels);

        $klasifikasi = $this->klasifikator->klasifikasikan($parsed, $existingArrays);

        return [
            ...$klasifikasi,
            'snapshot_hash' => $this->hitungSnapshotHash($existingModels),
        ];
    }

    /**
     * @param  array<string, mixed>  $previewState
     * @return array{
     *     referensi: string,
     *     ringkasan: array{baru: int, berubah: int, tetap: int, bermasalah: int, total: int},
     *     akun_baru_ids: list<string>,
     *     diperbarui_ids: list<string>
     * }
     */
    public function konfirmasi(
        array $previewState,
        ?string $operatorInternalId = null,
        ?string $ipAddress = null,
        ?callable $beforeCommitHook = null,
    ): array {
        /** @var list<string> $kesalahanFile */
        $kesalahanFile = $previewState['kesalahan_file'] ?? [];
        /** @var array{baru: int, berubah: int, tetap: int, bermasalah: int, total: int} $ringkasan */
        $ringkasan = $previewState['ringkasan'] ?? ['baru' => 0, 'berubah' => 0, 'tetap' => 0, 'bermasalah' => 0, 'total' => 0];
        $token = (string) ($previewState['token'] ?? '');
        $expectedSnapshotHash = (string) ($previewState['snapshot_hash'] ?? '');

        if ($token === '') {
            throw new InvalidArgumentException('Token konfirmasi pratinjau tidak valid.');
        }

        if ($kesalahanFile !== [] || $ringkasan['bermasalah'] > 0 || $ringkasan['total'] <= 0) {
            throw new InvalidArgumentException('Konfirmasi ditolak karena berkas masih memiliki kesalahan atau kosong.');
        }

        if ($ringkasan['total'] > KontrakImporAnggota::MAX_ROWS) {
            throw new InvalidArgumentException('Jumlah baris melebihi batas maksimal '.KontrakImporAnggota::MAX_ROWS.'.');
        }

        $lock = Cache::lock('impor_anggota:lock:'.$token, 15);
        if (! $lock->get()) {
            throw new KonfirmasiDuplikatException('Konfirmasi impor dengan token ini sedang diproses.');
        }

        try {
            if (! Cache::add('impor_anggota:used:'.$token, true, 3600)) {
                throw new KonfirmasiDuplikatException('Token konfirmasi impor ini sudah pernah digunakan.');
            }

            /** @var list<array<string, mixed>> $barisBaru */
            $barisBaru = $previewState['baru'] ?? [];
            /** @var list<array<string, mixed>> $barisBerubah */
            $barisBerubah = $previewState['berubah'] ?? [];
            /** @var list<array<string, mixed>> $barisTetap */
            $barisTetap = $previewState['tetap'] ?? [];

            $allRows = [...$barisBaru, ...$barisBerubah, ...$barisTetap];
            $nims = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['nim_nip'], $allRows)));
            $emails = array_values(array_unique(array_map(static fn (array $r): string => (string) $r['email'], $allRows)));

            $referensi = 'SIM-IMP-'.strtoupper(Str::random(8));

            try {
                return DB::transaction(function () use (
                    $nims,
                    $emails,
                    $expectedSnapshotHash,
                    $barisBaru,
                    $barisBerubah,
                    $barisTetap,
                    $ringkasan,
                    $operatorInternalId,
                    $ipAddress,
                    $referensi,
                    $beforeCommitHook,
                ): array {
                    $lockedModels = $this->ambilAnggotaTerkait($nims, $emails, lockForUpdate: true);
                    $actualSnapshotHash = $this->hitungSnapshotHash($lockedModels);

                    if ($expectedSnapshotHash !== '' && ! hash_equals($expectedSnapshotHash, $actualSnapshotHash)) {
                        throw new PratinjauUsangException('Data anggota di basis data berubah sejak pratinjau dibuat. Silakan buat pratinjau baru.');
                    }

                    $byNim = $lockedModels->keyBy('nim_nip');
                    $emailOwner = [];
                    foreach ($lockedModels as $m) {
                        if ($m->email !== null && $m->email !== '') {
                            $emailOwner[strtolower($m->email)] = $m->nim_nip;
                        }
                    }

                    $akunBaruIds = [];
                    $diperbaruiIds = [];
                    $today = Carbon::now('Asia/Jakarta')->toDateString();

                    foreach ($barisBaru as $row) {
                        $nim = (string) $row['nim_nip'];
                        $email = strtolower((string) $row['email']);

                        if ($byNim->has($nim)) {
                            throw new PratinjauUsangException("NIM/NIP '{$nim}' sudah terdaftar sejak pratinjau dibuat.");
                        }

                        if (isset($emailOwner[$email]) && $emailOwner[$email] !== $nim) {
                            throw new PratinjauUsangException("Email '{$email}' sudah dipakai anggota lain sejak pratinjau dibuat.");
                        }

                        $newId = $this->buatIdAnggotaUnik();
                        $prodiBaru = trim((string) ($row['jurusan_prodi'] ?? ''));
                        Anggota::query()->create([
                            'id_anggota' => $newId,
                            'nim_nip' => $nim,
                            'nama_lengkap' => (string) $row['nama_lengkap'],
                            'email' => $email,
                            'no_telepon' => (string) $row['no_telepon'],
                            'jenis_anggota' => (string) $row['jenis_anggota'],
                            'jurusan_prodi' => $prodiBaru === '' ? null : $prodiBaru,
                            'role' => 'anggota',
                            'status_aktif' => (bool) ($row['status_aktif'] ?? true),
                            'tanggal_daftar' => $today,
                            'password_hash' => null,
                        ]);

                        $emailOwner[$email] = $nim;
                        $akunBaruIds[] = $newId;
                    }

                    foreach ($barisBerubah as $row) {
                        $nim = (string) $row['nim_nip'];
                        $email = strtolower((string) $row['email']);
                        $existing = $byNim->get($nim);

                        if (! $existing instanceof Anggota) {
                            throw new PratinjauUsangException("Anggota '{$nim}' tidak lagi ditemukan sejak pratinjau dibuat.");
                        }

                        if (isset($emailOwner[$email]) && $emailOwner[$email] !== $nim) {
                            throw new PratinjauUsangException("Email '{$email}' konflik dengan anggota lain.");
                        }

                        $prodiUbah = trim((string) ($row['jurusan_prodi'] ?? ''));
                        $existing->nama_lengkap = (string) $row['nama_lengkap'];
                        $existing->email = $email;
                        $existing->no_telepon = (string) $row['no_telepon'];
                        $existing->jenis_anggota = (string) $row['jenis_anggota'];
                        $existing->jurusan_prodi = $prodiUbah === '' ? null : $prodiUbah;

                        if (array_key_exists('status_aktif', $row) && is_bool($row['status_aktif'])) {
                            $existing->status_aktif = $row['status_aktif'];
                        }

                        // Jangan mengubah id_anggota, role, password_hash, tanggal_daftar, atau rfid_tag_id.
                        $existing->save();
                        $emailOwner[$email] = $nim;
                        $diperbaruiIds[] = $existing->id_anggota;
                    }

                    AuditLog::query()->create([
                        'id_anggota' => $operatorInternalId,
                        'id_pengguna_internal' => $operatorInternalId,
                        'aksi' => 'impor_anggota',
                        'deskripsi' => (string) json_encode([
                            'referensi' => $referensi,
                            'baru' => count($akunBaruIds),
                            'berubah' => count($diperbaruiIds),
                            'tetap' => count($barisTetap),
                            'total' => $ringkasan['total'],
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'timestamp' => Carbon::now('Asia/Jakarta'),
                        'ip_address' => $ipAddress,
                    ]);

                    if ($beforeCommitHook !== null) {
                        $beforeCommitHook();
                    }

                    return [
                        'referensi' => $referensi,
                        'ringkasan' => [
                            'baru' => count($akunBaruIds),
                            'berubah' => count($diperbaruiIds),
                            'tetap' => count($barisTetap),
                            'bermasalah' => 0,
                            'total' => count($akunBaruIds) + count($diperbaruiIds) + count($barisTetap),
                        ],
                        'akun_baru_ids' => $akunBaruIds,
                        'diperbarui_ids' => $diperbaruiIds,
                    ];
                });
            } catch (Throwable $e) {
                if ($e instanceof PratinjauUsangException) {
                    throw $e;
                }

                // Izinkan percobaan ulang hanya bila transaksi gagal teknis (bukan replay/usang).
                Cache::forget('impor_anggota:used:'.$token);

                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<string>  $nims
     * @param  list<string>  $emails
     * @return Collection<int, Anggota>
     */
    private function ambilAnggotaTerkait(array $nims, array $emails, bool $lockForUpdate): Collection
    {
        if ($nims === [] && $emails === []) {
            return new Collection;
        }

        $query = Anggota::query()
            ->where(function ($q) use ($nims, $emails): void {
                if ($nims !== []) {
                    $q->whereIn('nim_nip', $nims);
                }
                if ($emails !== []) {
                    $q->orWhereIn('email', $emails);
                }
            })
            ->orderBy('nim_nip');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /**
     * @param  Collection<int, Anggota>  $models
     * @return list<array{
     *     nim_nip: string,
     *     nama_lengkap: string,
     *     email: string|null,
     *     no_telepon: string|null,
     *     jenis_anggota: string,
     *     jurusan_prodi: string|null,
     *     role: string,
     *     status_aktif: bool
     * }>
     */
    private function formatSnapshot(Collection $models): array
    {
        return array_values($models->map(static fn (Anggota $m): array => [
            'nim_nip' => $m->nim_nip,
            'nama_lengkap' => $m->nama_lengkap,
            'email' => $m->email,
            'no_telepon' => $m->no_telepon,
            'jenis_anggota' => $m->jenis_anggota,
            'jurusan_prodi' => $m->jurusan_prodi,
            'role' => $m->role ?: 'anggota',
            'status_aktif' => $m->isAktif(),
        ])->all());
    }

    /**
     * @param  Collection<int, Anggota>  $models
     */
    private function hitungSnapshotHash(Collection $models): string
    {
        $payload = $models->sortBy('nim_nip')->map(static fn (Anggota $m): array => [
            'id_anggota' => $m->id_anggota,
            'nim_nip' => $m->nim_nip,
            'nama_lengkap' => $m->nama_lengkap,
            'email' => $m->email,
            'no_telepon' => $m->no_telepon,
            'jenis_anggota' => $m->jenis_anggota,
            'jurusan_prodi' => $m->jurusan_prodi,
            'role' => $m->role ?: 'anggota',
            'status_aktif' => $m->isAktif(),
            'password_hash_present' => $m->password_hash !== null && $m->password_hash !== '',
        ])->values()->all();

        return hash('sha256', (string) json_encode($payload));
    }

    private function buatIdAnggotaUnik(): string
    {
        do {
            $id = 'ANG'.strtoupper(Str::random(13));
        } while (Anggota::query()->whereKey($id)->exists());

        return $id;
    }
}
