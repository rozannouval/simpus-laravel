import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    BookOpen,
    Camera,
    CameraOff,
    CheckCircle2,
    HelpCircle,
    Info,
    MapPin,
    Plus,
    QrCode,
    RotateCcw,
    Trash2,
    X,
} from 'lucide-react';
import {
    type FormEvent,
    useCallback,
    useEffect,
    useRef,
    useState,
} from 'react';
import { BookCover } from '@/components/simpus/book-cover';
import { PageHeader } from '@/components/simpus/page-header';
import {
    getKoleksiStatusInfo,
    StatusBadge,
} from '@/components/simpus/status-badge';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type {
    CameraErrorKind,
    CameraScannerHandle,
} from '@/lib/camera-qr-scanner';
import { createScanDeduplicator, parseQrKoleksi } from '@/lib/qr-parser';
import { dashboard } from '@/routes';
import { index as katalogIndex, show as katalogShow } from '@/routes/katalog';
import {
    cari as pindaiCari,
    index as pindaiIndex,
    konfirmasi as pindaiKonfirmasi,
    pratinjau as pindaiPratinjau,
} from '@/routes/pindai';
import { index as pinjamanIndex } from '@/routes/pinjaman';
import type {
    PindaiBukuItem,
    PindaiCariResponse,
    PindaiKonfirmasiResponse,
    PindaiPratinjauResponse,
    RingkasanAturanPinjam,
    StatusKelayakanPindai,
} from '@/types/pindai';

type Props = {
    ringkasanAturan: RingkasanAturanPinjam;
};

type CameraState = 'idle' | 'starting' | 'active' | 'paused' | 'error';

type ScanLookupResult = {
    buku: PindaiBukuItem;
    kelayakan: {
        layak: boolean;
        status: StatusKelayakanPindai;
        alasan: string[];
    };
};

type FeedbackNotice = {
    tone: 'error' | 'warning' | 'info';
    title: string;
    message: string;
};

type PendingKonfirmasi = {
    konfirmasi_token: string;
    id_transaksi: string;
    buku_ids: number[];
    created_at: number;
};

const PENDING_KONFIRMASI_KEY = 'simpus_pending_konfirmasi';
const PENDING_TTL_MS = 15 * 60 * 1000;

function readPendingKonfirmasi(): PendingKonfirmasi | null {
    if (typeof window === 'undefined') {
        return null;
    }
    try {
        const raw = window.sessionStorage.getItem(PENDING_KONFIRMASI_KEY);
        if (!raw) {
            return null;
        }
        const parsed = JSON.parse(raw) as Partial<PendingKonfirmasi>;
        if (
            typeof parsed.konfirmasi_token !== 'string' ||
            typeof parsed.id_transaksi !== 'string' ||
            !Array.isArray(parsed.buku_ids) ||
            typeof parsed.created_at !== 'number'
        ) {
            window.sessionStorage.removeItem(PENDING_KONFIRMASI_KEY);
            return null;
        }
        if (Date.now() - parsed.created_at > PENDING_TTL_MS) {
            window.sessionStorage.removeItem(PENDING_KONFIRMASI_KEY);
            return null;
        }
        return {
            konfirmasi_token: parsed.konfirmasi_token,
            id_transaksi: parsed.id_transaksi,
            buku_ids: parsed.buku_ids.filter(
                (id): id is number => typeof id === 'number' && id > 0,
            ),
            created_at: parsed.created_at,
        };
    } catch {
        return null;
    }
}

function savePendingKonfirmasi(pending: PendingKonfirmasi): void {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.sessionStorage.setItem(
            PENDING_KONFIRMASI_KEY,
            JSON.stringify(pending),
        );
    } catch {
        // ignore storage quota errors
    }
}

function clearPendingKonfirmasi(): void {
    if (typeof window === 'undefined') {
        return;
    }
    try {
        window.sessionStorage.removeItem(PENDING_KONFIRMASI_KEY);
    } catch {
        // ignore storage errors
    }
}

const currencyFormatter = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
});

function getXsrfToken(): string {
    if (typeof document === 'undefined') {
        return '';
    }
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));
    if (!match) {
        return '';
    }
    return decodeURIComponent(match.slice('XSRF-TOKEN='.length));
}

export default function PindaiIndex({ ringkasanAturan }: Props) {
    const [aturan, setAturan] =
        useState<RingkasanAturanPinjam>(ringkasanAturan);
    const [cameraState, setCameraState] = useState<CameraState>('idle');
    const [cameraError, setCameraError] = useState<{
        kind: CameraErrorKind;
        message: string;
    } | null>(null);
    const [manualCode, setManualCode] = useState('');
    const [lookupLoading, setLookupLoading] = useState(false);
    const [feedback, setFeedback] = useState<FeedbackNotice | null>(null);
    const [scanResult, setScanResult] = useState<ScanLookupResult | null>(null);
    const [cart, setCart] = useState<PindaiBukuItem[]>([]);
    const [previewLoading, setPreviewLoading] = useState(false);
    const [confirmLoading, setConfirmLoading] = useState(false);
    const [pendingRecovery, setPendingRecovery] =
        useState<PendingKonfirmasi | null>(null);
    const [previewResult, setPreviewResult] = useState<Extract<
        PindaiPratinjauResponse,
        { ok: true }
    > | null>(null);
    const [previewErrors, setPreviewErrors] = useState<string[]>([]);

    const videoRef = useRef<HTMLVideoElement | null>(null);
    const scannerHandleRef = useRef<CameraScannerHandle | null>(null);
    const mountedRef = useRef(true);
    const deduplicatorRef = useRef(createScanDeduplicator(2500));
    const cartRef = useRef<PindaiBukuItem[]>(cart);
    const lookupInFlightRef = useRef(false);

    useEffect(() => {
        cartRef.current = cart;
    }, [cart]);

    useEffect(() => {
        const stored = readPendingKonfirmasi();
        if (stored) {
            setPendingRecovery(stored);
        }
    }, []);

    const stopScanner = useCallback((nextState: CameraState = 'idle') => {
        if (scannerHandleRef.current) {
            scannerHandleRef.current.stop();
            scannerHandleRef.current = null;
        }
        if (mountedRef.current) {
            setCameraState(nextState);
        }
    }, []);

    useEffect(() => {
        mountedRef.current = true;
        const handleVisibilityChange = () => {
            if (document.hidden && scannerHandleRef.current) {
                stopScanner('idle');
            }
        };
        document.addEventListener('visibilitychange', handleVisibilityChange);

        return () => {
            mountedRef.current = false;
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
            if (scannerHandleRef.current) {
                scannerHandleRef.current.stop();
                scannerHandleRef.current = null;
            }
        };
    }, [stopScanner]);

    const lookupCode = useCallback(
        async (rawCode: string, fromCamera: boolean) => {
            if (lookupInFlightRef.current) {
                return;
            }

            const parsed = parseQrKoleksi(rawCode);
            if (!parsed.valid) {
                setScanResult(null);
                setFeedback({
                    tone: 'error',
                    title: 'Kode QR tidak valid',
                    message: parsed.pesanKesalahan,
                });
                return;
            }

            if (fromCamera) {
                stopScanner('paused');
            }

            lookupInFlightRef.current = true;
            setLookupLoading(true);
            setFeedback(null);
            setScanResult(null);
            setPreviewResult(null);
            setPreviewErrors([]);

            try {
                const response = await fetch(pindaiCari.url(), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': getXsrfToken(),
                    },
                    body: JSON.stringify({
                        kode: parsed.kodeResmi,
                        keranjang_ids: cartRef.current.map(
                            (item) => item.id_buku,
                        ),
                    }),
                });

                const payload = (await response.json()) as PindaiCariResponse;
                if (!mountedRef.current) {
                    return;
                }

                if (payload.ok) {
                    setAturan(payload.ringkasan_aturan);
                    setScanResult({
                        buku: payload.buku,
                        kelayakan: payload.kelayakan,
                    });
                    setManualCode('');
                } else if (payload.duplikat) {
                    setFeedback({
                        tone: 'info',
                        title: 'Sudah ada di keranjang',
                        message: payload.pesan,
                    });
                } else {
                    setFeedback({
                        tone: response.status === 404 ? 'warning' : 'error',
                        title:
                            response.status === 404
                                ? 'Koleksi tidak ditemukan'
                                : 'Kode tidak dapat diproses',
                        message:
                            payload.pesan ||
                            'Kode QR tidak dapat dicocokkan dengan katalog perpustakaan.',
                    });
                }
            } catch {
                if (mountedRef.current) {
                    setFeedback({
                        tone: 'error',
                        title: 'Koneksi terputus',
                        message:
                            'Gagal menghubungi server untuk memeriksa kode buku. Periksa jaringan lalu coba lagi.',
                    });
                }
            } finally {
                lookupInFlightRef.current = false;
                if (mountedRef.current) {
                    setLookupLoading(false);
                }
            }
        },
        [stopScanner],
    );

    const startCamera = useCallback(async () => {
        if (cameraState === 'starting' || cameraState === 'active') {
            return;
        }

        stopScanner('starting');
        setCameraError(null);
        setFeedback(null);
        setScanResult(null);
        deduplicatorRef.current.reset();

        // Wait one frame so the <video> element is mounted and ready
        await new Promise<void>((resolve) => {
            window.requestAnimationFrame(() => resolve());
        });

        const videoEl = videoRef.current;
        if (!videoEl || !mountedRef.current) {
            setCameraState('idle');
            return;
        }

        try {
            // Dynamic import keeps @zxing/browser out of the initial page bundle
            const { startCameraScanner } =
                await import('@/lib/camera-qr-scanner');

            const handle = await startCameraScanner(videoEl, {
                onDecode(text) {
                    const accepted = deduplicatorRef.current.shouldAccept(
                        text,
                        Date.now(),
                        cartRef.current.map((item) => item.id_buku),
                    );
                    if (!accepted) {
                        return;
                    }
                    void lookupCode(text, true);
                },
                onError(kind, message) {
                    if (!mountedRef.current) {
                        return;
                    }
                    scannerHandleRef.current = null;
                    setCameraError({ kind, message });
                    setCameraState('error');
                },
            });

            if (!mountedRef.current) {
                handle?.stop();
                return;
            }

            if (handle) {
                scannerHandleRef.current = handle;
                setCameraState('active');
            }
        } catch {
            if (mountedRef.current) {
                setCameraError({
                    kind: 'unknown',
                    message:
                        'Gagal memuat modul pemindai kamera. Gunakan input kode label manual sebagai alternatif.',
                });
                setCameraState('error');
            }
        }
    }, [cameraState, lookupCode, stopScanner]);

    const handleManualSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void lookupCode(manualCode, false);
    };

    const handleAddToCart = (buku: PindaiBukuItem) => {
        setCart((prev) => {
            if (prev.some((item) => item.id_buku === buku.id_buku)) {
                return prev;
            }
            return [...prev, buku];
        });
        setScanResult(null);
        setFeedback({
            tone: 'info',
            title: 'Ditambahkan ke keranjang',
            message: `"${buku.judul}" berhasil ditambahkan. Anda dapat memindai buku lain atau memeriksa pratinjau.`,
        });
        setPreviewResult(null);
        setPreviewErrors([]);
    };

    const handleRemoveFromCart = (idBuku: number) => {
        setCart((prev) => prev.filter((item) => item.id_buku !== idBuku));
        setPreviewResult(null);
        setPreviewErrors([]);
    };

    const handleCancelAll = () => {
        stopScanner('idle');
        deduplicatorRef.current.reset();
        clearPendingKonfirmasi();
        setPendingRecovery(null);
        setCart([]);
        setScanResult(null);
        setFeedback(null);
        setCameraError(null);
        setManualCode('');
        setPreviewResult(null);
        setPreviewErrors([]);
    };

    const submitConfirmation = async (pending: PendingKonfirmasi) => {
        if (confirmLoading) {
            return;
        }

        stopScanner('idle');
        setConfirmLoading(true);
        setPreviewErrors([]);
        savePendingKonfirmasi(pending);
        setPendingRecovery(pending);

        try {
            const response = await fetch(pindaiKonfirmasi.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify({
                    konfirmasi_token: pending.konfirmasi_token,
                    buku_ids: pending.buku_ids,
                }),
            });

            const payload = (await response.json()) as PindaiKonfirmasiResponse;
            if (!mountedRef.current) {
                return;
            }

            if (response.ok && payload.ok) {
                clearPendingKonfirmasi();
                setPendingRecovery(null);
                setCart([]);
                setPreviewResult(null);
                router.visit(payload.bukti_url);
                return;
            }

            clearPendingKonfirmasi();
            setPendingRecovery(null);
            if (!payload.ok && payload.ringkasan_aturan) {
                setAturan(payload.ringkasan_aturan);
            }
            setPreviewResult(null);
            setPreviewErrors(
                !payload.ok && payload.alasan && payload.alasan.length > 0
                    ? payload.alasan
                    : [
                          'Konfirmasi pinjaman tidak dapat diproses. Silakan periksa pratinjau kembali.',
                      ],
            );
        } catch {
            if (mountedRef.current) {
                setPendingRecovery(pending);
                setPreviewErrors([]);
            }
        } finally {
            if (mountedRef.current) {
                setConfirmLoading(false);
            }
        }
    };

    const handleConfirmBorrow = () => {
        if (!previewResult || !previewResult.konfirmasi_token) {
            return;
        }
        const pending: PendingKonfirmasi = {
            konfirmasi_token: previewResult.konfirmasi_token,
            id_transaksi: previewResult.id_transaksi_pratinjau,
            buku_ids: previewResult.items.map((item) => item.id_buku),
            created_at: Date.now(),
        };
        void submitConfirmation(pending);
    };

    const handleRetryPending = () => {
        if (!pendingRecovery) {
            return;
        }
        void submitConfirmation(pendingRecovery);
    };

    const handleDismissPending = () => {
        clearPendingKonfirmasi();
        setPendingRecovery(null);
    };

    const handleVerifyPreview = async () => {
        if (cart.length === 0 || previewLoading) {
            return;
        }

        stopScanner('idle');
        setPreviewLoading(true);
        setPreviewResult(null);
        setPreviewErrors([]);

        try {
            const response = await fetch(pindaiPratinjau.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify({
                    buku_ids: cart.map((item) => item.id_buku),
                }),
            });

            const payload = (await response.json()) as PindaiPratinjauResponse;
            if (!mountedRef.current) {
                return;
            }

            if (payload.ok) {
                setAturan(payload.ringkasan_aturan);
                setPreviewResult(payload);
            } else {
                if (payload.ringkasan_aturan) {
                    setAturan(payload.ringkasan_aturan);
                }
                setPreviewErrors(
                    payload.alasan && payload.alasan.length > 0
                        ? payload.alasan
                        : ['Pratinjau keranjang tidak memenuhi aturan pinjam.'],
                );
            }
        } catch {
            if (mountedRef.current) {
                setPreviewErrors([
                    'Koneksi terputus saat memeriksa pratinjau. Tidak ada stok atau transaksi yang berubah.',
                ]);
            }
        } finally {
            if (mountedRef.current) {
                setPreviewLoading(false);
            }
        }
    };

    const usedQuota = aturan.pinjaman_aktif + cart.length;
    const quotaRemainingAfterCart = Math.max(0, aturan.kuota_maks - usedQuota);

    return (
        <>
            <Head title="Pindai QR Buku" />

            <div className="flex flex-col gap-7">
                <PageHeader
                    title="Pindai QR buku"
                    description="Arahkan kamera ke label QR resmi SiMPus pada buku atau masukkan kode label secara manual. Stok tidak berubah sebelum konfirmasi akhir."
                    meta={`Kuota ${usedQuota}/${aturan.kuota_maks} buku`}
                />

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    {/* Left column: Camera & manual code lookup */}
                    <div className="flex min-w-0 flex-col gap-5 lg:col-span-7">
                        <section
                            aria-label="Pemindai kamera QR"
                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:p-5"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <QrCode
                                        className="size-5 text-primary"
                                        aria-hidden="true"
                                    />
                                    <h2 className="font-display text-lg font-semibold text-foreground">
                                        Kamera perangkat
                                    </h2>
                                </div>

                                {cameraState === 'active' ||
                                cameraState === 'starting' ? (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => stopScanner('idle')}
                                        className="min-h-10"
                                    >
                                        <CameraOff
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Tutup kamera
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        onClick={() => void startCamera()}
                                        className="min-h-10 font-semibold"
                                    >
                                        <Camera
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        {cameraState === 'paused'
                                            ? 'Pindai buku lain'
                                            : cameraState === 'error'
                                              ? 'Coba buka kamera lagi'
                                              : 'Buka kamera'}
                                    </Button>
                                )}
                            </div>

                            {/* Video Viewport */}
                            <div className="relative overflow-hidden rounded-lg border border-border bg-background">
                                <video
                                    ref={videoRef}
                                    muted
                                    playsInline
                                    className={
                                        cameraState === 'active' ||
                                        cameraState === 'starting'
                                            ? 'aspect-[4/3] w-full bg-black object-cover'
                                            : 'hidden'
                                    }
                                />

                                {cameraState === 'starting' && (
                                    <div className="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-black/70 text-sm text-white">
                                        <Spinner className="size-5" />
                                        <span>Menyiapkan kamera belakang…</span>
                                    </div>
                                )}

                                {cameraState === 'active' && (
                                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                        <div className="size-48 rounded-xl border-2 border-[#F3BA57] shadow-[0_0_0_9999px_rgba(0,0,0,0.32)] sm:size-56" />
                                    </div>
                                )}

                                {cameraState === 'idle' && (
                                    <div className="flex flex-col items-center gap-2 px-4 py-10 text-center">
                                        <Camera
                                            className="size-8 text-muted-foreground"
                                            strokeWidth={1.5}
                                            aria-hidden="true"
                                        />
                                        <p className="text-sm font-medium text-foreground">
                                            Kamera belum diaktifkan
                                        </p>
                                        <p className="max-w-sm text-xs leading-relaxed text-muted-foreground">
                                            Izin kamera hanya diminta saat Anda
                                            menekan tombol &ldquo;Buka
                                            kamera&rdquo;. Frame kamera diproses
                                            di perangkat dan tidak disimpan.
                                        </p>
                                    </div>
                                )}

                                {cameraState === 'paused' && (
                                    <div className="flex flex-col items-center gap-2 px-4 py-8 text-center">
                                        <CheckCircle2
                                            className="size-7 text-primary"
                                            aria-hidden="true"
                                        />
                                        <p className="text-sm font-medium text-foreground">
                                            Pemindai dijeda sementara
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Periksa hasil buku di bawah ini,
                                            lalu tekan &ldquo;Pindai buku
                                            lain&rdquo; bila perlu.
                                        </p>
                                    </div>
                                )}

                                {cameraState === 'error' && cameraError && (
                                    <div className="flex flex-col gap-3 p-4">
                                        <Alert className="border-status-warning-border bg-warning text-warning-foreground">
                                            <AlertTriangle aria-hidden="true" />
                                            <AlertTitle>
                                                Kamera tidak dapat digunakan
                                            </AlertTitle>
                                            <AlertDescription className="text-current">
                                                {cameraError.message}
                                            </AlertDescription>
                                        </Alert>

                                        <div className="flex flex-col gap-1.5 rounded-lg bg-card p-3.5 text-xs leading-relaxed text-muted-foreground">
                                            <span className="inline-flex items-center gap-1.5 font-semibold text-foreground">
                                                <HelpCircle
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                Cara memulihkan akses
                                            </span>
                                            <ol className="list-inside list-decimal space-y-1">
                                                <li>
                                                    Ketuk ikon gembok atau
                                                    pengaturan situs di bilah
                                                    alamat peramban.
                                                </li>
                                                <li>
                                                    Ubah izin{' '}
                                                    <strong>Kamera</strong>{' '}
                                                    menjadi{' '}
                                                    <strong>Izinkan</strong>,
                                                    lalu tekan{' '}
                                                    <strong>
                                                        Coba buka kamera lagi
                                                    </strong>
                                                    .
                                                </li>
                                                <li>
                                                    Atau gunakan formulir kode
                                                    label di bawah ini maupun
                                                    minta bantuan petugas di
                                                    meja layanan.
                                                </li>
                                            </ol>
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Manual Label Input Fallback */}
                            <form
                                onSubmit={handleManualSubmit}
                                className="flex flex-col gap-2 border-t border-border pt-4"
                            >
                                <Label htmlFor="kode-qr-manual">
                                    Atau masukkan kode label buku secara manual
                                </Label>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <Input
                                        id="kode-qr-manual"
                                        type="text"
                                        value={manualCode}
                                        onChange={(e) =>
                                            setManualCode(e.target.value)
                                        }
                                        placeholder="Contoh: SIMPUS:BOOK:1"
                                        autoComplete="off"
                                        spellCheck={false}
                                        className="h-11 flex-1 bg-background"
                                    />
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={lookupLoading}
                                        className="h-11 shrink-0 px-5 font-semibold"
                                    >
                                        {lookupLoading ? (
                                            <Spinner className="size-4" />
                                        ) : null}
                                        Periksa kode
                                    </Button>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Hanya menerima kode resmi{' '}
                                    <span className="font-semibold text-foreground">
                                        SIMPUS:BOOK:&lt;ID&gt;
                                    </span>{' '}
                                    tanpa tautan URL atau spasi tambahan.
                                </p>
                            </form>
                        </section>

                        {/* Lookup Feedback */}
                        {lookupLoading && (
                            <div className="flex items-center gap-2.5 rounded-xl border border-border bg-card px-4 py-3 text-sm text-muted-foreground">
                                <Spinner className="size-4" />
                                <span>
                                    Memeriksa data buku dan aturan pinjam…
                                </span>
                            </div>
                        )}

                        {feedback && (
                            <Alert
                                className={
                                    feedback.tone === 'error'
                                        ? 'border-status-danger-border bg-status-danger-bg text-status-danger-fg'
                                        : feedback.tone === 'warning'
                                          ? 'border-status-warning-border bg-warning text-warning-foreground'
                                          : 'border-border bg-card text-foreground'
                                }
                            >
                                {feedback.tone === 'info' ? (
                                    <Info aria-hidden="true" />
                                ) : (
                                    <AlertTriangle aria-hidden="true" />
                                )}
                                <AlertTitle>{feedback.title}</AlertTitle>
                                <AlertDescription className="text-current">
                                    {feedback.message}
                                </AlertDescription>
                            </Alert>
                        )}

                        {/* Scanned Book Result */}
                        {scanResult && (
                            <section
                                aria-label="Hasil pemindaian buku"
                                className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:p-5"
                            >
                                <div className="flex items-start gap-4">
                                    <BookCover
                                        judul={scanResult.buku.judul}
                                        pengarang={scanResult.buku.pengarang}
                                        jenis={scanResult.buku.jenis_koleksi}
                                        lokasiRak={scanResult.buku.lokasi_rak}
                                        coverImage={scanResult.buku.cover_image}
                                        size="md"
                                    />
                                    <div className="flex min-w-0 flex-1 flex-col gap-1.5">
                                        <span className="text-xs font-medium text-muted-foreground tabular-nums">
                                            {scanResult.buku.kode_qr} ·{' '}
                                            {scanResult.buku.jenis_label}
                                        </span>
                                        <h3 className="font-display text-lg leading-snug font-semibold text-foreground">
                                            {scanResult.buku.judul}
                                        </h3>
                                        <p className="text-sm text-muted-foreground">
                                            {scanResult.buku.pengarang}
                                        </p>
                                        <div className="flex flex-wrap items-center gap-2 pt-1">
                                            {(() => {
                                                const st = getKoleksiStatusInfo(
                                                    {
                                                        ...scanResult.buku,
                                                        penerbit: null,
                                                        tahun_terbit: null,
                                                        kategori: null,
                                                        sinopsis: null,
                                                    },
                                                );
                                                return (
                                                    <>
                                                        <StatusBadge
                                                            variant={st.variant}
                                                            label={st.label}
                                                        />
                                                        <span className="text-xs font-medium text-muted-foreground tabular-nums">
                                                            {st.stockText}
                                                        </span>
                                                    </>
                                                );
                                            })()}
                                            <span className="inline-flex items-center gap-1 text-xs text-muted-foreground tabular-nums">
                                                <MapPin
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                {scanResult.buku.lokasi_rak ??
                                                    'Akses digital'}
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                {scanResult.kelayakan.layak ? (
                                    <div className="flex flex-col gap-3 border-t border-border pt-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                            <span>
                                                Rencana kembali:{' '}
                                                <strong className="text-foreground">
                                                    {
                                                        aturan.tanggal_kembali_label
                                                    }
                                                </strong>
                                            </span>
                                            <span>
                                                Denda terlambat:{' '}
                                                <strong className="text-foreground">
                                                    {aturan.tarif_denda_per_hari ===
                                                    0
                                                        ? 'Rp0 (Dosen)'
                                                        : `${currencyFormatter.format(aturan.tarif_denda_per_hari)}/hari/buku`}
                                                </strong>
                                            </span>
                                        </div>

                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                onClick={() =>
                                                    handleAddToCart(
                                                        scanResult.buku,
                                                    )
                                                }
                                                className="min-h-11 flex-1 font-semibold sm:flex-none"
                                            >
                                                <Plus
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                                Tambahkan ke keranjang
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    setScanResult(null)
                                                }
                                                className="min-h-11"
                                            >
                                                Abaikan
                                            </Button>
                                        </div>
                                    </div>
                                ) : (
                                    <Alert className="border-status-warning-border bg-warning text-warning-foreground">
                                        <AlertTriangle aria-hidden="true" />
                                        <AlertTitle>
                                            {scanResult.kelayakan.status ===
                                            'stok_habis'
                                                ? 'Stok sedang habis'
                                                : 'Tidak dapat dipinjam keluar'}
                                        </AlertTitle>
                                        <AlertDescription className="flex flex-col gap-2 text-current">
                                            <ul className="list-inside list-disc space-y-0.5">
                                                {scanResult.kelayakan.alasan.map(
                                                    (item) => (
                                                        <li key={item}>
                                                            {item}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                            <Link
                                                href={katalogShow.url(
                                                    scanResult.buku.id_buku,
                                                )}
                                                className="inline-flex w-fit items-center gap-1 font-semibold underline underline-offset-4"
                                            >
                                                Lihat detail di katalog
                                                <ArrowRight
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                            </Link>
                                        </AlertDescription>
                                    </Alert>
                                )}
                            </section>
                        )}
                    </div>

                    {/* Right column: Borrow cart & rules */}
                    <aside className="flex min-w-0 flex-col gap-5 lg:col-span-5">
                        <section
                            aria-labelledby="heading-keranjang-pinjam"
                            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:p-5"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <h2
                                    id="heading-keranjang-pinjam"
                                    className="font-display text-lg font-semibold text-foreground"
                                >
                                    Keranjang pinjam
                                </h2>
                                <span className="rounded-full bg-secondary px-2.5 py-0.5 text-xs font-semibold text-secondary-foreground tabular-nums">
                                    {cart.length} buku
                                </span>
                            </div>

                            {cart.length === 0 ? (
                                <div className="flex flex-col items-center gap-2 rounded-lg border border-dashed border-border bg-background px-4 py-8 text-center">
                                    <BookOpen
                                        className="size-6 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <p className="text-sm font-medium text-foreground">
                                        Keranjang masih kosong
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Pindai label QR buku atau masukkan
                                        kodenya untuk melihat pratinjau
                                        peminjaman.
                                    </p>
                                </div>
                            ) : (
                                <ul className="divide-y divide-border border-y border-border">
                                    {cart.map((buku) => (
                                        <li
                                            key={buku.id_buku}
                                            className="flex items-start gap-3 py-3"
                                        >
                                            <BookCover
                                                judul={buku.judul}
                                                pengarang={buku.pengarang}
                                                jenis={buku.jenis_koleksi}
                                                lokasiRak={buku.lokasi_rak}
                                                coverImage={buku.cover_image}
                                                size="xs"
                                            />
                                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                                <span className="line-clamp-2 text-sm font-semibold text-foreground">
                                                    {buku.judul}
                                                </span>
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    {buku.lokasi_rak ?? '—'} ·{' '}
                                                    {buku.tersedia}/
                                                    {buku.jumlah_eksemplar} eks
                                                </span>
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Hapus ${buku.judul} dari keranjang`}
                                                onClick={() =>
                                                    handleRemoveFromCart(
                                                        buku.id_buku,
                                                    )
                                                }
                                                className="size-10 shrink-0 text-muted-foreground hover:text-destructive"
                                            >
                                                <Trash2
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {/* Rules Summary */}
                            <dl className="grid grid-cols-1 gap-2 rounded-lg bg-background p-3.5 text-xs">
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">
                                        Tanggal pinjam
                                    </dt>
                                    <dd className="font-semibold text-foreground tabular-nums">
                                        {aturan.tanggal_pinjam_label}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">
                                        Jatuh tempo rencana
                                    </dt>
                                    <dd className="font-semibold text-foreground tabular-nums">
                                        {aturan.tanggal_kembali_label}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">
                                        Durasi pinjam
                                    </dt>
                                    <dd className="text-right font-medium text-foreground">
                                        {aturan.durasi_label}
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">
                                        Sisa kuota aktif
                                    </dt>
                                    <dd className="font-semibold text-foreground tabular-nums">
                                        {quotaRemainingAfterCart} dari{' '}
                                        {aturan.kuota_maks} buku
                                    </dd>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <dt className="text-muted-foreground">
                                        Tarif keterlambatan
                                    </dt>
                                    <dd className="font-semibold text-foreground tabular-nums">
                                        {aturan.tarif_denda_per_hari === 0
                                            ? 'Rp0 (Dosen)'
                                            : `${currencyFormatter.format(aturan.tarif_denda_per_hari)}/hari/buku`}
                                    </dd>
                                </div>
                                {aturan.tunggakan_denda > 0 && (
                                    <div className="flex items-center justify-between gap-2 text-status-danger-fg">
                                        <dt className="font-semibold">
                                            Tunggakan aktif
                                        </dt>
                                        <dd className="font-bold tabular-nums">
                                            {currencyFormatter.format(
                                                aturan.tunggakan_denda,
                                            )}
                                        </dd>
                                    </div>
                                )}
                            </dl>

                            {previewErrors.length > 0 && (
                                <Alert className="border-status-danger-border bg-status-danger-bg text-status-danger-fg">
                                    <AlertTriangle aria-hidden="true" />
                                    <AlertTitle>
                                        Pratinjau tidak memenuhi syarat
                                    </AlertTitle>
                                    <AlertDescription className="text-current">
                                        <ul className="list-inside list-disc space-y-0.5">
                                            {previewErrors.map((err) => (
                                                <li key={err}>{err}</li>
                                            ))}
                                        </ul>
                                    </AlertDescription>
                                </Alert>
                            )}

                            {pendingRecovery && !confirmLoading && (
                                <Alert className="border-status-warning-border bg-warning text-warning-foreground">
                                    <AlertTriangle aria-hidden="true" />
                                    <AlertTitle>Pemulihan koneksi</AlertTitle>
                                    <AlertDescription className="flex flex-col gap-2 text-current">
                                        <span>
                                            Konfirmasi transaksi{' '}
                                            <strong className="tabular-nums">
                                                {pendingRecovery.id_transaksi}
                                            </strong>{' '}
                                            mungkin belum selesai karena respons
                                            terputus. Mengirim ulang dengan
                                            token yang sama aman dan tidak akan
                                            menggandakan pinjaman.
                                        </span>
                                        <div className="flex flex-wrap gap-2 pt-1">
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={handleRetryPending}
                                                className="font-semibold"
                                            >
                                                Coba kirim ulang konfirmasi
                                                (aman)
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                asChild
                                            >
                                                <Link href={pinjamanIndex()}>
                                                    Periksa Pinjaman Saya
                                                </Link>
                                            </Button>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={handleDismissPending}
                                            >
                                                Abaikan
                                            </Button>
                                        </div>
                                    </AlertDescription>
                                </Alert>
                            )}

                            {previewResult && (
                                <Alert className="border-status-available-border bg-status-available-bg text-status-available-fg">
                                    <CheckCircle2 aria-hidden="true" />
                                    <AlertTitle>
                                        Pratinjau valid (
                                        {previewResult.jumlah_buku} buku)
                                    </AlertTitle>
                                    <AlertDescription className="text-current">
                                        {previewResult.catatan_tahap}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <div className="flex flex-col gap-2">
                                {previewResult ? (
                                    <Button
                                        type="button"
                                        disabled={confirmLoading}
                                        onClick={handleConfirmBorrow}
                                        className="min-h-11 w-full font-semibold"
                                    >
                                        {confirmLoading ? (
                                            <Spinner className="size-4" />
                                        ) : null}
                                        Konfirmasi pinjam (
                                        {previewResult.jumlah_buku} buku)
                                    </Button>
                                ) : (
                                    <Button
                                        type="button"
                                        disabled={
                                            cart.length === 0 ||
                                            previewLoading ||
                                            confirmLoading
                                        }
                                        onClick={() =>
                                            void handleVerifyPreview()
                                        }
                                        className="min-h-11 w-full font-semibold"
                                    >
                                        {previewLoading ? (
                                            <Spinner className="size-4" />
                                        ) : null}
                                        Periksa pratinjau ({cart.length} buku)
                                    </Button>
                                )}

                                <div className="grid grid-cols-2 gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={confirmLoading}
                                        onClick={() => void startCamera()}
                                        className="min-h-10"
                                    >
                                        <Plus
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Tambah buku
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={handleCancelAll}
                                        disabled={
                                            confirmLoading ||
                                            (cart.length === 0 &&
                                                !scanResult &&
                                                !feedback &&
                                                !pendingRecovery &&
                                                cameraState === 'idle')
                                        }
                                        className="min-h-10"
                                    >
                                        <X
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        Batal
                                    </Button>
                                </div>
                            </div>
                        </section>

                        <div className="flex flex-wrap items-center justify-between gap-2 px-1 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1">
                                <RotateCcw
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                Stok tidak berubah sebelum konfirmasi akhir.
                            </span>
                            <Link
                                href={katalogIndex()}
                                className="font-semibold text-primary underline-offset-4 hover:underline"
                            >
                                Buka katalog
                            </Link>
                        </div>
                    </aside>
                </div>
            </div>
        </>
    );
}

PindaiIndex.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: dashboard(),
        },
        {
            title: 'Pindai QR',
            href: pindaiIndex(),
        },
    ],
};
