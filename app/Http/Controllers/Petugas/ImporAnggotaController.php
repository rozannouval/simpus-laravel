<?php

namespace App\Http\Controllers\Petugas;

use App\Domain\Impor\GeneratorTemplateAnggota;
use App\Domain\Impor\ImporAnggotaParser;
use App\Domain\Impor\KlasifikasiPratinjauAnggota;
use App\Http\Controllers\Controller;
use App\Models\Anggota;
use App\Models\PenggunaInternal;
use App\Services\Impor\KonfirmasiDuplikatException;
use App\Services\Impor\PratinjauUsangException;
use App\Services\Impor\SinkronisasiAnggotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ImporAnggotaController extends Controller
{
    private const SESSION_KEY = 'impor_anggota_pratinjau';

    private const PREVIEW_TTL_MINUTES = 15;

    public function index(Request $request): Response
    {
        $state = $request->session()->get(self::SESSION_KEY);
        $validState = $this->validSessionState($request, $state);

        if ($state !== null && $validState === null) {
            $request->session()->forget(self::SESSION_KEY);
        }

        $hasilKonfirmasi = $request->session()->get('impor_anggota_hasil');

        $step = 1;
        if (is_array($hasilKonfirmasi)) {
            $step = 4;
        } elseif ($validState !== null) {
            $step = 2;
        }

        return Inertia::render('petugas/impor-anggota', [
            'step' => $step,
            'pratinjau' => $validState !== null ? [
                'token' => $validState['token'],
                'nama_file' => $validState['nama_file'],
                'format' => $validState['format'],
                'dibuat_pada' => $validState['dibuat_pada'],
                'kedaluwarsa_pada' => $validState['kedaluwarsa_pada'],
                'kesalahan_file' => $validState['kesalahan_file'],
                'ringkasan' => $validState['ringkasan'],
                'baru' => $validState['baru'],
                'berubah' => $validState['berubah'],
                'tetap' => $validState['tetap'],
                'bermasalah' => $validState['bermasalah'],
                'bisa_konfirmasi' => $validState['kesalahan_file'] === []
                    && $validState['ringkasan']['bermasalah'] === 0
                    && $validState['ringkasan']['total'] > 0,
            ] : null,
            'hasil' => is_array($hasilKonfirmasi) ? $hasilKonfirmasi : null,
            'batas' => [
                'max_mib' => 5,
                'max_rows' => 5000,
                'ttl_menit' => self::PREVIEW_TTL_MINUTES,
            ],
        ]);
    }

    public function template(string $format, GeneratorTemplateAnggota $generator): HttpResponse
    {
        if ($format === 'csv') {
            return response($generator->buatTemplateCsv(), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="template-anggota-simpus.csv"',
            ]);
        }

        return response($generator->buatTemplateXlsx(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="template-anggota-simpus.xlsx"',
        ]);
    }

    public function pratinjau(
        Request $request,
        ImporAnggotaParser $parser,
        KlasifikasiPratinjauAnggota $klasifikator,
        SinkronisasiAnggotaService $sinkronisasi,
    ): RedirectResponse {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'extensions:csv,xlsx'],
        ], [
            'file.required' => 'Pilih berkas CSV atau XLSX terlebih dahulu.',
            'file.max' => 'Ukuran berkas maksimal 5 MiB.',
            'file.extensions' => 'Hanya format .csv dan .xlsx yang didukung.',
        ]);

        $uploadedFile = $request->file('file');
        $extension = strtolower($uploadedFile->getClientOriginalExtension());
        $originalName = Str::limit($uploadedFile->getClientOriginalName(), 120, '');
        $realPath = $uploadedFile->getRealPath();
        $fileHash = $realPath !== false ? (string) hash_file('sha256', $realPath) : '';

        $tempPath = $uploadedFile->store('private-impor-tmp');
        $fullTempPath = $tempPath !== false ? storage_path('app/private/'.$tempPath) : null;

        try {
            $parsePath = ($fullTempPath !== null && is_file($fullTempPath))
                ? $fullTempPath
                : ($realPath !== false ? $realPath : '');

            $parsed = $parser->parse($parsePath, $extension);
            $hasTable = $this->hasAnggotaTable();

            if ($hasTable && $parsed->kesalahanFile === []) {
                $klasifikasi = $sinkronisasi->buatPratinjauDariDb($parsed);
                $snapshotHash = $klasifikasi['snapshot_hash'];
            } else {
                $klasifikasi = $klasifikator->klasifikasikan($parsed, []);
                $snapshotHash = '';
            }
        } finally {
            if ($fullTempPath !== null && is_file($fullTempPath)) {
                @unlink($fullTempPath);
            }
        }

        $now = Carbon::now('Asia/Jakarta');
        $operatorId = $this->operatorId($request);

        $request->session()->forget('impor_anggota_hasil');
        $request->session()->put(self::SESSION_KEY, [
            'token' => (string) Str::uuid(),
            'operator_id' => $operatorId,
            'file_hash' => $fileHash,
            'snapshot_hash' => $snapshotHash,
            'nama_file' => $originalName,
            'format' => $extension,
            'dibuat_pada' => $now->toIso8601String(),
            'kedaluwarsa_pada' => $now->addMinutes(self::PREVIEW_TTL_MINUTES)->toIso8601String(),
            'kesalahan_file' => $parsed->kesalahanFile,
            'baru' => $klasifikasi['baru'],
            'berubah' => $klasifikasi['berubah'],
            'tetap' => $klasifikasi['tetap'],
            'bermasalah' => $klasifikasi['bermasalah'],
            'ringkasan' => $klasifikasi['ringkasan'],
        ]);

        return to_route('petugas.impor-anggota.index');
    }

    public function konfirmasi(Request $request, SinkronisasiAnggotaService $sinkronisasi): RedirectResponse
    {
        $token = (string) $request->input('token', '');
        $state = $this->validSessionState($request, $request->session()->get(self::SESSION_KEY));

        if ($state === null || $token === '' || ! hash_equals($state['token'], $token)) {
            return to_route('petugas.impor-anggota.index')
                ->withErrors(['konfirmasi' => 'Pratinjau tidak ditemukan, kedaluwarsa, atau tidak cocok. Silakan unggah ulang berkas.'])
                ->setStatusCode(422);
        }

        if ($state['kesalahan_file'] !== [] || $state['ringkasan']['bermasalah'] > 0 || $state['ringkasan']['total'] === 0) {
            return to_route('petugas.impor-anggota.index')
                ->withErrors(['konfirmasi' => 'Konfirmasi diblokir karena masih terdapat kesalahan berkas atau baris bermasalah.'])
                ->setStatusCode(422);
        }

        if (! $this->hasAnggotaTable()) {
            $request->session()->forget(self::SESSION_KEY);
            $request->session()->flash('impor_anggota_hasil', [
                'referensi' => 'SIM-IMP-'.strtoupper(Str::random(8)),
                'waktu' => Carbon::now('Asia/Jakarta')->format('d M Y H:i').' WIB',
                'status_simpan' => 'simulasi_belum_disimpan',
                'pesan' => 'Seluruh baris lulus validasi pratinjau. Tabel anggota belum tersedia pada koneksi aktif.',
                'ringkasan' => $state['ringkasan'],
            ]);

            return to_route('petugas.impor-anggota.index');
        }

        $internal = $request->user('internal');

        try {
            $hasil = $sinkronisasi->konfirmasi(
                previewState: $state,
                operatorInternalId: $internal instanceof PenggunaInternal ? $internal->id_pengguna : null,
                ipAddress: $request->ip(),
            );
        } catch (PratinjauUsangException|KonfirmasiDuplikatException $e) {
            $request->session()->forget(self::SESSION_KEY);

            return to_route('petugas.impor-anggota.index')
                ->withErrors(['konfirmasi' => $e->getMessage()])
                ->setStatusCode(422);
        }

        $request->session()->forget(self::SESSION_KEY);
        $request->session()->flash('impor_anggota_hasil', [
            'referensi' => $hasil['referensi'],
            'waktu' => Carbon::now('Asia/Jakarta')->format('d M Y H:i').' WIB',
            'status_simpan' => 'tersimpan',
            'pesan' => 'Sinkronisasi data anggota berhasil disimpan dalam satu transaksi atomik.',
            'ringkasan' => $hasil['ringkasan'],
        ]);

        return to_route('petugas.impor-anggota.index');
    }

    public function unduhKesalahan(Request $request, GeneratorTemplateAnggota $generator): HttpResponse|RedirectResponse
    {
        $state = $this->validSessionState($request, $request->session()->get(self::SESSION_KEY));

        if ($state === null || $state['bermasalah'] === []) {
            return to_route('petugas.impor-anggota.index')
                ->withErrors(['konfirmasi' => 'Tidak ada daftar kesalahan yang dapat diunduh.']);
        }

        return response($generator->buatCsvKesalahan($state['bermasalah']), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="kesalahan-impor-anggota.csv"',
        ]);
    }

    public function batal(Request $request): RedirectResponse
    {
        $request->session()->forget([self::SESSION_KEY, 'impor_anggota_hasil']);

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Pratinjau impor dibatalkan. Tidak ada data yang diubah.']);

        return to_route('petugas.impor-anggota.index');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validSessionState(Request $request, mixed $state): ?array
    {
        if (! is_array($state)) {
            return null;
        }

        if (($state['operator_id'] ?? '') !== $this->operatorId($request)) {
            return null;
        }

        $expiry = isset($state['kedaluwarsa_pada']) ? Carbon::parse((string) $state['kedaluwarsa_pada']) : null;
        if ($expiry === null || Carbon::now('Asia/Jakarta')->greaterThan($expiry)) {
            return null;
        }

        return $state;
    }

    private function operatorId(Request $request): string
    {
        $user = $request->user('internal') ?? $request->user();

        if ($user instanceof PenggunaInternal) {
            return $user->id_pengguna;
        }

        return $user instanceof Anggota ? $user->id_anggota : '';
    }

    private function hasAnggotaTable(): bool
    {
        return Schema::hasTable('anggota');
    }
}
