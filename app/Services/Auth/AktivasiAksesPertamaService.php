<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Mail\UndanganAktivasiAnggota;
use App\Models\Anggota;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class AktivasiAksesPertamaService
{
    private const TOKEN_PREFIX = 'aktivasi_anggota:token:';

    private const MEMBER_PREFIX = 'aktivasi_anggota:member:';

    /**
     * @return array{diterbitkan: bool, terkirim: bool, token: string|null, alasan: string|null}
     */
    public function terbitkanUndangan(
        Anggota $anggota,
        int $ttlMenit = 60,
        ?callable $pengirim = null,
    ): array {
        if ($anggota->password_hash !== null && $anggota->password_hash !== '') {
            return [
                'diterbitkan' => false,
                'terkirim' => false,
                'token' => null,
                'alasan' => 'Akun sudah memiliki kata sandi.',
            ];
        }

        if (! $anggota->isAktif()) {
            return [
                'diterbitkan' => false,
                'terkirim' => false,
                'token' => null,
                'alasan' => 'Akun tidak aktif.',
            ];
        }

        if ($anggota->email === null || trim($anggota->email) === '') {
            return [
                'diterbitkan' => false,
                'terkirim' => false,
                'token' => null,
                'alasan' => 'Alamat email anggota belum tersedia.',
            ];
        }

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $expiry = $now->addMinutes($ttlMenit);

        Cache::put(self::TOKEN_PREFIX.$tokenHash, [
            'id_anggota' => $anggota->id_anggota,
            'nim_nip' => $anggota->nim_nip,
            'kedaluwarsa_pada' => $expiry->toIso8601String(),
        ], $expiry);

        Cache::put(self::MEMBER_PREFIX.$anggota->id_anggota, $tokenHash, $expiry);

        $tautan = rtrim((string) config('app.url'), '/').'/aktivasi/'.$plainToken;

        try {
            if ($pengirim !== null) {
                $pengirim($anggota, $plainToken, $tautan, $ttlMenit);
            } else {
                Mail::to($anggota->email)->send(new UndanganAktivasiAnggota(
                    namaLengkap: $anggota->nama_lengkap,
                    nimNip: $anggota->nim_nip,
                    tautanAktivasi: $tautan,
                    kedaluwarsaMenit: $ttlMenit,
                ));
            }
        } catch (Throwable $e) {
            return [
                'diterbitkan' => true,
                'terkirim' => false,
                'token' => $plainToken,
                'alasan' => $e->getMessage(),
            ];
        }

        return [
            'diterbitkan' => true,
            'terkirim' => true,
            'token' => $plainToken,
            'alasan' => null,
        ];
    }

    /**
     * @return array{diterbitkan: bool, terkirim: bool, token: string|null, alasan: string|null}
     */
    public function kirimUlangUndangan(
        Anggota $anggota,
        int $ttlMenit = 60,
        ?callable $pengirim = null,
    ): array {
        $oldHash = Cache::pull(self::MEMBER_PREFIX.$anggota->id_anggota);
        if (is_string($oldHash) && $oldHash !== '') {
            Cache::forget(self::TOKEN_PREFIX.$oldHash);
        }

        return $this->terbitkanUndangan($anggota, $ttlMenit, $pengirim);
    }

    /**
     * @return array{berhasil: bool, alasan: string|null}
     */
    public function aktivasiDanSetelSandi(
        string $plainToken,
        string $sandiBaru,
        ?string $ipAddress = null,
    ): array {
        if (trim($plainToken) === '' || trim($sandiBaru) === '') {
            return ['berhasil' => false, 'alasan' => 'Token atau kata sandi baru tidak valid.'];
        }

        $tokenHash = hash('sha256', $plainToken);
        $payload = Cache::pull(self::TOKEN_PREFIX.$tokenHash);

        if (! is_array($payload)) {
            return ['berhasil' => false, 'alasan' => 'Token aktivasi tidak valid atau sudah pernah digunakan.'];
        }

        $expiry = isset($payload['kedaluwarsa_pada'])
            ? CarbonImmutable::parse((string) $payload['kedaluwarsa_pada'])
            : null;

        if ($expiry === null || CarbonImmutable::now('Asia/Jakarta')->greaterThan($expiry)) {
            return ['berhasil' => false, 'alasan' => 'Token aktivasi telah kedaluwarsa.'];
        }

        $idAnggota = (string) ($payload['id_anggota'] ?? '');
        $anggota = Anggota::query()->whereKey($idAnggota)->first();

        if (! $anggota instanceof Anggota || ! $anggota->isAktif()) {
            return ['berhasil' => false, 'alasan' => 'Akun anggota tidak ditemukan atau tidak aktif.'];
        }

        if ($anggota->password_hash !== null && $anggota->password_hash !== '') {
            return ['berhasil' => false, 'alasan' => 'Akun anggota sudah diaktivasi sebelumnya.'];
        }

        $anggota->password_hash = $sandiBaru;
        $anggota->save();

        Cache::forget(self::MEMBER_PREFIX.$anggota->id_anggota);

        AuditLog::query()->create([
            'id_anggota' => $anggota->id_anggota,
            'id_pengguna_internal' => null,
            'aksi' => 'aktivasi_akses_pertama',
            'deskripsi' => 'Anggota berhasil mengaktifkan akses pertama dan menyetel kata sandi lokal.',
            'timestamp' => CarbonImmutable::now('Asia/Jakarta'),
            'ip_address' => $ipAddress,
        ]);

        return ['berhasil' => true, 'alasan' => null];
    }
}
