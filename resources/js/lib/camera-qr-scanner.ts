export type CameraErrorKind =
    | 'permission_denied'
    | 'no_camera'
    | 'camera_busy'
    | 'unsupported'
    | 'unknown';

export type CameraScannerHandle = {
    stop: () => void;
};

export type StartCameraScannerCallbacks = {
    onDecode: (text: string) => void;
    onError: (kind: CameraErrorKind, message: string) => void;
};

function classifyCameraError(error: unknown): {
    kind: CameraErrorKind;
    message: string;
} {
    const rawName =
        error && typeof error === 'object' && 'name' in error
            ? (error as { name?: unknown }).name
            : undefined;
    const name = typeof rawName === 'string' ? rawName : '';

    if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
        return {
            kind: 'permission_denied',
            message:
                'Izin kamera ditolak oleh peramban. Aktifkan izin kamera pada pengaturan situs lalu coba kembali.',
        };
    }

    if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
        return {
            kind: 'no_camera',
            message:
                'Kamera tidak ditemukan pada perangkat ini. Gunakan input kode label manual atau minta bantuan petugas.',
        };
    }

    if (name === 'NotReadableError' || name === 'TrackStartError') {
        return {
            kind: 'camera_busy',
            message:
                'Kamera sedang digunakan oleh aplikasi lain. Tutup aplikasi tersebut lalu coba buka kamera kembali.',
        };
    }

    if (name === 'NotSupportedError' || name === 'SecurityError') {
        return {
            kind: 'unsupported',
            message:
                'Akses kamera memerlukan koneksi HTTPS tepercaya atau localhost. Gunakan input kode label manual sebagai alternatif.',
        };
    }

    return {
        kind: 'unknown',
        message:
            'Tidak dapat memulai pemindai kamera. Coba lagi atau masukkan kode label buku secara manual.',
    };
}

export async function startCameraScanner(
    videoEl: HTMLVideoElement,
    callbacks: StartCameraScannerCallbacks,
): Promise<CameraScannerHandle | null> {
    if (
        typeof window === 'undefined' ||
        !window.isSecureContext ||
        !navigator.mediaDevices?.getUserMedia
    ) {
        callbacks.onError(
            'unsupported',
            'Akses kamera hanya tersedia pada konteks aman (HTTPS atau localhost) dengan peramban yang mendukung. Gunakan input kode label manual sebagai alternatif.',
        );
        return null;
    }

    let stream: MediaStream | null = null;
    let controls: { stop: () => void } | null = null;
    let stopped = false;

    const cleanup = () => {
        if (stopped) {
            return;
        }
        stopped = true;
        try {
            controls?.stop();
        } catch {
            // ignore stop errors when camera was already released
        }
        controls = null;
        if (stream) {
            for (const track of stream.getTracks()) {
                try {
                    track.stop();
                } catch {
                    // ignore track stop failures
                }
            }
            stream = null;
        }
        if (videoEl.srcObject) {
            videoEl.srcObject = null;
        }
    };

    try {
        const { BrowserQRCodeReader } = await import('@zxing/browser');

        stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' },
            },
            audio: false,
        });

        const reader = new BrowserQRCodeReader();
        controls = await reader.decodeFromStream(stream, videoEl, (result) => {
            if (stopped || !result) {
                return;
            }
            const text = result.getText();
            if (text) {
                callbacks.onDecode(text);
            }
        });

        return { stop: cleanup };
    } catch (error) {
        cleanup();
        const classified = classifyCameraError(error);
        callbacks.onError(classified.kind, classified.message);
        return null;
    }
}
