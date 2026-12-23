<?php

declare(strict_types=1);

namespace App\Services\Sirkulasi;

use Carbon\CarbonImmutable;
use RuntimeException;

final class LayananTokenKonfirmasiPinjam
{
    /**
     * @param  list<int>  $bukuIds
     * @return array{token: string, id_transaksi: string, kedaluwarsa_pada: int}
     */
    public function terbitkan(
        string $idAnggota,
        array $bukuIds,
        string $metodeDeteksi,
        ?string $petugasId,
        ?string $sessionId,
        CarbonImmutable $sekarang,
        int $ttlDetik = 900,
    ): array {
        $sortedIds = $this->normalizeIds($bukuIds);
        $issuedAt = $sekarang->getTimestamp();
        $expiresAt = $issuedAt + $ttlDetik;
        $idTransaksi = 'TX-'.$sekarang->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(6)));

        $secret = $this->signingKey();
        $payload = [
            'v' => 1,
            'tx' => $idTransaksi,
            'ang' => $idAnggota,
            'met' => $metodeDeteksi,
            'ptg' => $petugasId,
            'ids' => $sortedIds,
            'iat' => $issuedAt,
            'exp' => $expiresAt,
            'sid' => $sessionId !== null ? hash_hmac('sha256', $sessionId, $secret) : null,
        ];

        $encodedPayload = $this->base64UrlEncode((string) json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));

        return [
            'token' => $encodedPayload.'.'.$signature,
            'id_transaksi' => $idTransaksi,
            'kedaluwarsa_pada' => $expiresAt,
        ];
    }

    /**
     * @param  list<int>  $requestedBukuIds
     * @return array{id_transaksi: string, buku_ids: list<int>}
     */
    public function verifikasi(
        string $token,
        string $expectedAnggotaId,
        array $requestedBukuIds,
        string $expectedMetode,
        ?string $expectedPetugasId,
        ?string $expectedSessionId,
        CarbonImmutable $sekarang,
    ): array {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new TokenKonfirmasiTidakValidException('Token konfirmasi tidak valid. Silakan ulangi pratinjau pinjaman.');
        }

        [$encodedPayload, $encodedSig] = $parts;
        $secret = $this->signingKey();
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));

        if (! hash_equals($expectedSig, $encodedSig)) {
            throw new TokenKonfirmasiTidakValidException('Token konfirmasi tidak sah. Silakan ulangi pratinjau pinjaman.');
        }

        $rawJson = $this->base64UrlDecode($encodedPayload);
        if ($rawJson === null) {
            throw new TokenKonfirmasiTidakValidException('Isi token konfirmasi tidak dapat dibaca.');
        }

        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded)) {
            throw new TokenKonfirmasiTidakValidException('Format token konfirmasi tidak valid.');
        }

        $version = $decoded['v'] ?? null;
        $tx = $decoded['tx'] ?? null;
        $ang = $decoded['ang'] ?? null;
        $met = $decoded['met'] ?? null;
        $ptg = $decoded['ptg'] ?? null;
        $ids = $decoded['ids'] ?? null;
        $exp = $decoded['exp'] ?? null;
        $sid = $decoded['sid'] ?? null;

        if (
            $version !== 1
            || ! is_string($tx) || $tx === '' || strlen($tx) > 30
            || ! is_string($ang)
            || ! is_string($met)
            || ($ptg !== null && ! is_string($ptg))
            || ! is_array($ids)
            || ! is_int($exp)
            || ($sid !== null && ! is_string($sid))
        ) {
            throw new TokenKonfirmasiTidakValidException('Struktur token konfirmasi tidak lengkap.');
        }

        /** @var list<int> $tokenIds */
        $tokenIds = [];
        foreach ($ids as $id) {
            if (! is_int($id) || $id <= 0) {
                throw new TokenKonfirmasiTidakValidException('Daftar buku pada token konfirmasi tidak valid.');
            }
            $tokenIds[] = $id;
        }
        $sortedTokenIds = $this->normalizeIds($tokenIds);
        $sortedRequestedIds = $this->normalizeIds($requestedBukuIds);

        if (
            ! hash_equals($ang, $expectedAnggotaId)
            || $met !== $expectedMetode
            || $ptg !== $expectedPetugasId
            || $sortedTokenIds !== $sortedRequestedIds
        ) {
            throw new TokenKonfirmasiTidakValidException('Token konfirmasi tidak cocok dengan sesi atau isi keranjang saat ini.');
        }

        if ($sid !== null) {
            if ($expectedSessionId === null) {
                throw new TokenKonfirmasiTidakValidException('Sesi konfirmasi tidak sesuai. Silakan ulangi pratinjau pinjaman.');
            }
            $expectedSid = hash_hmac('sha256', $expectedSessionId, $secret);
            if (! hash_equals($sid, $expectedSid)) {
                throw new TokenKonfirmasiTidakValidException('Token konfirmasi berasal dari sesi lain. Silakan ulangi pratinjau.');
            }
        }

        if ($sekarang->getTimestamp() > $exp) {
            throw new TokenKonfirmasiKedaluwarsaException('Token konfirmasi telah kedaluwarsa. Silakan periksa pratinjau kembali.');
        }

        return [
            'id_transaksi' => $tx,
            'buku_ids' => $sortedTokenIds,
        ];
    }

    /**
     * @param  list<int>  $bukuIds
     * @return list<int>
     */
    private function normalizeIds(array $bukuIds): array
    {
        $unique = [];
        foreach ($bukuIds as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $unique[$intId] = $intId;
            }
        }
        $sorted = array_values($unique);
        sort($sorted, SORT_NUMERIC);

        return $sorted;
    }

    private function signingKey(): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('APP_KEY belum dikonfigurasi untuk penandatanganan token konfirmasi.');
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false && $decoded !== '') {
                return $decoded;
            }
        }

        return $key;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $value): ?string
    {
        $remainder = strlen($value) % 4;
        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
