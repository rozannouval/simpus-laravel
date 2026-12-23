export type QrParseResult =
    | {
          valid: true;
          idBuku: number;
          kodeResmi: string;
      }
    | {
          valid: false;
          kodeKesalahan:
              | 'KOSONG'
              | 'URL_DITOLAK'
              | 'INVENTARIS_BELUM_AKTIF'
              | 'FORMAT_NOL_AWAL'
              | 'FORMAT_TIDAK_VALID'
              | 'ID_DI_LUAR_RENTANG';
          pesanKesalahan: string;
      };

const MAX_MYSQL_INT = '2147483647';

export function parseQrKoleksi(raw: string): QrParseResult {
    if (raw === '') {
        return {
            valid: false,
            kodeKesalahan: 'KOSONG',
            pesanKesalahan:
                'Kode QR kosong. Pindai label QR resmi SiMPus (SIMPUS:BOOK:<ID>).',
        };
    }

    const lower = raw.toLowerCase();
    if (
        lower.includes('://') ||
        lower.startsWith('http://') ||
        lower.startsWith('https://') ||
        lower.startsWith('www.')
    ) {
        return {
            valid: false,
            kodeKesalahan: 'URL_DITOLAK',
            pesanKesalahan:
                'Tautan URL tidak diterima. Pindai label QR resmi SiMPus (SIMPUS:BOOK:<ID>).',
        };
    }

    if (/^SIMPUS:BOOK:INV-/i.test(raw)) {
        return {
            valid: false,
            kodeKesalahan: 'INVENTARIS_BELUM_AKTIF',
            pesanKesalahan:
                'Format kode inventaris per salinan belum diaktifkan. Gunakan label QR judul (SIMPUS:BOOK:<ID>).',
        };
    }

    if (/^SIMPUS:BOOK:0[0-9]*$/.test(raw)) {
        return {
            valid: false,
            kodeKesalahan: 'FORMAT_NOL_AWAL',
            pesanKesalahan:
                'ID buku pada kode QR tidak boleh bernilai nol atau diawali angka nol.',
        };
    }

    const match = /^SIMPUS:BOOK:([1-9][0-9]*)$/.exec(raw);
    if (!match) {
        return {
            valid: false,
            kodeKesalahan: 'FORMAT_TIDAK_VALID',
            pesanKesalahan:
                'Format kode QR tidak dikenali. Gunakan format resmi SIMPUS:BOOK:<ID>.',
        };
    }

    const digits = match[1];
    if (
        digits.length > MAX_MYSQL_INT.length ||
        (digits.length === MAX_MYSQL_INT.length && digits > MAX_MYSQL_INT)
    ) {
        return {
            valid: false,
            kodeKesalahan: 'ID_DI_LUAR_RENTANG',
            pesanKesalahan:
                'ID buku pada kode QR di luar rentang yang didukung.',
        };
    }

    const idBuku = Number(digits);
    return {
        valid: true,
        idBuku,
        kodeResmi: `SIMPUS:BOOK:${idBuku}`,
    };
}

export type ScanDeduplicator = {
    shouldAccept: (raw: string, nowMs: number, cartIds: number[]) => boolean;
    reset: () => void;
};

export function createScanDeduplicator(cooldownMs = 2500): ScanDeduplicator {
    let lastRaw: string | null = null;
    let lastTimestamp = 0;

    return {
        shouldAccept(raw: string, nowMs: number, cartIds: number[]): boolean {
            if (lastRaw === raw && nowMs - lastTimestamp < cooldownMs) {
                return false;
            }

            const parsed = parseQrKoleksi(raw);
            if (parsed.valid && cartIds.includes(parsed.idBuku)) {
                lastRaw = raw;
                lastTimestamp = nowMs;
                return false;
            }

            lastRaw = raw;
            lastTimestamp = nowMs;
            return true;
        },
        reset(): void {
            lastRaw = null;
            lastTimestamp = 0;
        },
    };
}
