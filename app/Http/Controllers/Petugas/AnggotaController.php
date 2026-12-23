<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Petugas\UbahStatusAnggotaRequest;
use App\Http\Requests\Petugas\UpdateAnggotaRequest;
use App\Models\Anggota;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class AnggotaController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'prodi' => ['nullable', 'string', 'max:50'],
            'jenis' => ['nullable', 'string', 'in:mahasiswa,dosen,pegawai'],
            'role' => ['nullable', 'string', 'in:anggota,petugas,pimpinan'],
            'status' => ['nullable', 'string', 'in:aktif,nonaktif'],
        ]);

        $queryText = trim((string) ($validated['q'] ?? ''));
        $prodi = trim((string) ($validated['prodi'] ?? ''));
        $jenis = (string) ($validated['jenis'] ?? '');
        $role = (string) ($validated['role'] ?? '');
        $status = (string) ($validated['status'] ?? '');

        $hasPeminjaman = Schema::hasTable('peminjaman');
        $hasDetail = Schema::hasTable('detail_peminjaman');

        /** @var Builder<Anggota> $query */
        $query = Anggota::query()->select([
            'id_anggota',
            'nim_nip',
            'nama_lengkap',
            'email',
            'no_telepon',
            'jenis_anggota',
            'jurusan_prodi',
            'role',
            'status_aktif',
            'tanggal_daftar',
        ]);

        if ($queryText !== '') {
            $needle = '%'.$queryText.'%';
            $query->where(static function (Builder $builder) use ($needle): void {
                $builder->where('nim_nip', 'like', $needle)
                    ->orWhere('nama_lengkap', 'like', $needle)
                    ->orWhere('email', 'like', $needle)
                    ->orWhere('jurusan_prodi', 'like', $needle)
                    ->orWhere('id_anggota', 'like', $needle);
            });
        }

        if ($prodi !== '') {
            $query->where('jurusan_prodi', $prodi);
        }

        if ($jenis !== '') {
            $query->where('jenis_anggota', $jenis);
        }

        if ($role !== '') {
            $query->where('role', $role);
        }

        if ($status === 'aktif') {
            $query->where('status_aktif', true);
        } elseif ($status === 'nonaktif') {
            $query->where('status_aktif', false);
        }

        $paginator = $query->orderBy('nama_lengkap')
            ->paginate(10)
            ->withQueryString();

        /** @var list<string> $pageMemberIds */
        $pageMemberIds = array_values(array_map(
            static fn (Anggota $row): string => $row->id_anggota,
            $paginator->items(),
        ));

        /** @var array<string, int> $pinjamanCounts */
        $pinjamanCounts = [];
        if ($pageMemberIds !== [] && $hasPeminjaman) {
            if ($hasDetail) {
                $rows = DB::table('detail_peminjaman')
                    ->join('peminjaman', 'detail_peminjaman.id_transaksi', '=', 'peminjaman.id_transaksi')
                    ->whereIn('peminjaman.id_anggota', $pageMemberIds)
                    ->whereIn('peminjaman.status', ['dipinjam', 'terlambat'])
                    ->where('detail_peminjaman.status_detail', 'dipinjam')
                    ->groupBy('peminjaman.id_anggota')
                    ->select([
                        'peminjaman.id_anggota',
                        DB::raw('COUNT(detail_peminjaman.id_detail) AS total_unit'),
                    ])
                    ->get();

                foreach ($rows as $row) {
                    $pinjamanCounts[(string) $row->id_anggota] = (int) $row->total_unit;
                }
            } else {
                $rows = DB::table('peminjaman')
                    ->whereIn('id_anggota', $pageMemberIds)
                    ->whereIn('status', ['dipinjam', 'terlambat'])
                    ->groupBy('id_anggota')
                    ->select([
                        'id_anggota',
                        DB::raw('COUNT(*) AS total_unit'),
                    ])
                    ->get();

                foreach ($rows as $row) {
                    $pinjamanCounts[(string) $row->id_anggota] = (int) $row->total_unit;
                }
            }
        }

        $items = array_values(array_map(static function (Anggota $row) use ($pinjamanCounts): array {
            return [
                'id_anggota' => $row->id_anggota,
                'nim_nip' => $row->nim_nip,
                'nama_lengkap' => $row->nama_lengkap,
                'email' => $row->email,
                'no_telepon' => $row->no_telepon,
                'jenis_anggota' => $row->jenis_anggota,
                'jurusan_prodi' => $row->jurusan_prodi,
                'role' => $row->role ?: 'anggota',
                'status_aktif' => $row->isAktif(),
                'tanggal_daftar' => $row->tanggal_daftar?->toDateString(),
                'pinjaman_aktif_count' => $pinjamanCounts[$row->id_anggota] ?? 0,
            ];
        }, $paginator->items()));

        $prodiOptions = Anggota::query()
            ->whereNotNull('jurusan_prodi')
            ->where('jurusan_prodi', '!=', '')
            ->distinct()
            ->orderBy('jurusan_prodi')
            ->pluck('jurusan_prodi')
            ->map(static fn (mixed $value): string => (string) $value)
            ->values()
            ->all();

        $total = Anggota::query()->count();
        $aktif = Anggota::query()->where('status_aktif', true)->count();

        return Inertia::render('petugas/anggota/index', [
            'anggota' => $items,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
            'ringkasan' => [
                'total' => $total,
                'aktif' => $aktif,
                'nonaktif' => max(0, $total - $aktif),
            ],
            'filters' => [
                'q' => $queryText,
                'prodi' => $prodi,
                'jenis' => $jenis,
                'role' => $role,
                'status' => $status,
            ],
            'prodiOptions' => $prodiOptions,
        ]);
    }

    public function show(Request $request, Anggota $anggota): Response
    {
        $hasPeminjaman = Schema::hasTable('peminjaman');
        $hasDetail = Schema::hasTable('detail_peminjaman');
        $hasDenda = Schema::hasTable('denda');
        $hasAudit = Schema::hasTable('audit_log');

        $backParams = $this->extractBackQueryParams($request);
        $backUrl = route('petugas.anggota.index', $backParams);

        $pinjamanTerbukaCount = 0;
        $dendaBelumBayar = 0;
        $riwayatPinjaman = [];

        if ($hasPeminjaman) {
            $pinjamanTerbukaCount = DB::table('peminjaman')
                ->where('id_anggota', $anggota->id_anggota)
                ->whereIn('status', ['dipinjam', 'terlambat'])
                ->count();

            $historyQuery = DB::table('peminjaman')
                ->where('id_anggota', $anggota->id_anggota)
                ->orderByDesc('tanggal_pinjam')
                ->orderByDesc('id_transaksi')
                ->limit(15);

            if ($hasDetail) {
                $historyQuery->leftJoin('detail_peminjaman', 'peminjaman.id_transaksi', '=', 'detail_peminjaman.id_transaksi')
                    ->groupBy([
                        'peminjaman.id_transaksi',
                        'peminjaman.tanggal_pinjam',
                        'peminjaman.tanggal_kembali_rencana',
                        'peminjaman.tanggal_kembali_aktual',
                        'peminjaman.status',
                        'peminjaman.total_denda',
                        'peminjaman.status_denda',
                    ])
                    ->select([
                        'peminjaman.id_transaksi',
                        'peminjaman.tanggal_pinjam',
                        'peminjaman.tanggal_kembali_rencana',
                        'peminjaman.tanggal_kembali_aktual',
                        'peminjaman.status',
                        'peminjaman.total_denda',
                        'peminjaman.status_denda',
                        DB::raw('COUNT(detail_peminjaman.id_detail) AS jumlah_buku'),
                    ]);
            } else {
                $historyQuery->select([
                    'peminjaman.id_transaksi',
                    'peminjaman.tanggal_pinjam',
                    'peminjaman.tanggal_kembali_rencana',
                    'peminjaman.tanggal_kembali_aktual',
                    'peminjaman.status',
                    'peminjaman.total_denda',
                    'peminjaman.status_denda',
                ]);
            }

            $riwayatPinjaman = array_values($historyQuery->get()->map(static fn (object $row): array => [
                'id_transaksi' => (string) $row->id_transaksi,
                'tanggal_pinjam' => (string) $row->tanggal_pinjam,
                'tanggal_kembali_rencana' => (string) $row->tanggal_kembali_rencana,
                'tanggal_kembali_aktual' => $row->tanggal_kembali_aktual !== null ? (string) $row->tanggal_kembali_aktual : null,
                'status' => (string) $row->status,
                'jumlah_buku' => isset($row->jumlah_buku) ? (int) $row->jumlah_buku : 0,
                'total_denda' => (float) ($row->total_denda ?? 0),
                'status_denda' => (string) ($row->status_denda ?? 'tidak_ada_denda'),
            ])->all());
        }

        if ($hasPeminjaman && $hasDenda) {
            $dendaBelumBayar = (int) DB::table('denda')
                ->join('peminjaman', 'denda.id_transaksi', '=', 'peminjaman.id_transaksi')
                ->where('peminjaman.id_anggota', $anggota->id_anggota)
                ->where('denda.status_pembayaran', 'belum_bayar')
                ->sum('denda.nominal_denda');
        }

        $auditLogs = [];
        if ($hasAudit) {
            $auditLogs = array_values(DB::table('audit_log')
                ->leftJoin('anggota as pelaku', 'audit_log.id_pengguna_internal', '=', 'pelaku.id_anggota')
                ->where('audit_log.id_anggota', $anggota->id_anggota)
                ->orderByDesc('audit_log.timestamp')
                ->orderByDesc('audit_log.id_log')
                ->limit(10)
                ->select([
                    'audit_log.id_log',
                    'audit_log.aksi',
                    'audit_log.deskripsi',
                    'audit_log.timestamp',
                    'pelaku.nama_lengkap as pelaku_nama',
                ])
                ->get()
                ->map(static fn (object $row): array => [
                    'id_log' => (int) $row->id_log,
                    'aksi' => (string) ($row->aksi ?? ''),
                    'deskripsi' => (string) ($row->deskripsi ?? ''),
                    'timestamp' => $row->timestamp !== null ? (string) $row->timestamp : null,
                    'pelaku_nama' => $row->pelaku_nama !== null ? (string) $row->pelaku_nama : null,
                ])->all());
        }

        return Inertia::render('petugas/anggota/show', [
            'anggota' => [
                'id_anggota' => $anggota->id_anggota,
                'nim_nip' => $anggota->nim_nip,
                'nama_lengkap' => $anggota->nama_lengkap,
                'email' => $anggota->email,
                'no_telepon' => $anggota->no_telepon,
                'jenis_anggota' => $anggota->jenis_anggota,
                'jurusan_prodi' => $anggota->jurusan_prodi,
                'role' => $anggota->role ?: 'anggota',
                'status_aktif' => $anggota->isAktif(),
                'tanggal_daftar' => $anggota->tanggal_daftar?->toDateString(),
                'pinjaman_terbuka_count' => $pinjamanTerbukaCount,
                'denda_belum_bayar' => $dendaBelumBayar,
            ],
            'riwayatPinjaman' => $riwayatPinjaman,
            'auditLogs' => $auditLogs,
            'backUrl' => $backUrl,
        ]);
    }

    public function update(UpdateAnggotaRequest $request, Anggota $anggota): RedirectResponse
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $validated = $request->validated();

        $nextValues = [
            'nama_lengkap' => trim((string) $validated['nama_lengkap']),
            'email' => isset($validated['email']) && trim((string) $validated['email']) !== ''
                ? trim((string) $validated['email'])
                : null,
            'no_telepon' => isset($validated['no_telepon']) && trim((string) $validated['no_telepon']) !== ''
                ? trim((string) $validated['no_telepon'])
                : null,
            'jurusan_prodi' => isset($validated['jurusan_prodi']) && trim((string) $validated['jurusan_prodi']) !== ''
                ? trim((string) $validated['jurusan_prodi'])
                : null,
        ];

        $changedFields = [];
        foreach ($nextValues as $field => $newValue) {
            $oldValue = $anggota->getAttribute($field);
            if ((string) ($oldValue ?? '') !== (string) ($newValue ?? '')) {
                $changedFields[] = $field;
            }
        }

        if ($changedFields === []) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'Tidak ada perubahan data untuk disimpan.']);

            return to_route('petugas.anggota.show', $anggota);
        }

        DB::transaction(function () use ($anggota, $nextValues, $changedFields, $operator, $request): void {
            $locked = Anggota::query()
                ->whereKey($anggota->id_anggota)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->fill($nextValues);
            $locked->save();

            AuditLog::query()->create([
                'id_anggota' => $locked->id_anggota,
                'id_pengguna_internal' => $operator->id_anggota,
                'aksi' => 'perbarui_anggota',
                'deskripsi' => 'Memperbarui bidang: '.implode(', ', $changedFields),
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Data anggota berhasil diperbarui.']);

        return to_route('petugas.anggota.show', $anggota);
    }

    public function deactivate(UbahStatusAnggotaRequest $request, Anggota $anggota): RedirectResponse
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $alasan = trim((string) $request->validated('alasan'));

        DB::transaction(function () use ($anggota, $alasan, $operator, $request): void {
            $locked = Anggota::query()
                ->whereKey($anggota->id_anggota)
                ->lockForUpdate()
                ->firstOrFail();

            $openLoans = Schema::hasTable('peminjaman')
                ? DB::table('peminjaman')
                    ->where('id_anggota', $locked->id_anggota)
                    ->whereIn('status', ['dipinjam', 'terlambat'])
                    ->count()
                : 0;

            $locked->status_aktif = false;
            $locked->save();

            $deskripsi = 'Penonaktifan akun. Alasan: '.$alasan;
            if ($openLoans > 0) {
                $deskripsi .= ' (Catatan: masih ada '.$openLoans.' pinjaman terbuka)';
            }

            AuditLog::query()->create([
                'id_anggota' => $locked->id_anggota,
                'id_pengguna_internal' => $operator->id_anggota,
                'aksi' => 'nonaktifkan_anggota',
                'deskripsi' => $deskripsi,
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Akun anggota dinonaktifkan dan dicatat pada audit log.']);

        return to_route('petugas.anggota.show', $anggota);
    }

    public function activate(UbahStatusAnggotaRequest $request, Anggota $anggota): RedirectResponse
    {
        $operator = $request->user('web');
        abort_unless($operator instanceof Anggota && $operator->isAktif() && $operator->isPetugas(), 403);

        $alasan = trim((string) $request->validated('alasan'));

        DB::transaction(function () use ($anggota, $alasan, $operator, $request): void {
            $locked = Anggota::query()
                ->whereKey($anggota->id_anggota)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->status_aktif = true;
            $locked->save();

            AuditLog::query()->create([
                'id_anggota' => $locked->id_anggota,
                'id_pengguna_internal' => $operator->id_anggota,
                'aksi' => 'aktifkan_anggota',
                'deskripsi' => 'Aktivasi kembali akun. Alasan: '.$alasan,
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => $request->ip(),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun anggota diaktifkan kembali.']);

        return to_route('petugas.anggota.show', $anggota);
    }

    /**
     * @return array<string, string|int>
     */
    private function extractBackQueryParams(Request $request): array
    {
        $params = [];

        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $params['q'] = mb_substr($q, 0, 100);
        }

        $prodi = trim((string) $request->query('prodi', ''));
        if ($prodi !== '') {
            $params['prodi'] = mb_substr($prodi, 0, 50);
        }

        $jenis = (string) $request->query('jenis', '');
        if (in_array($jenis, Anggota::JENIS_ANGGOTA, true)) {
            $params['jenis'] = $jenis;
        }

        $role = (string) $request->query('role', '');
        if (in_array($role, Anggota::ROLES, true)) {
            $params['role'] = $role;
        }

        $status = (string) $request->query('status', '');
        if ($status === 'aktif' || $status === 'nonaktif') {
            $params['status'] = $status;
        }

        $page = $request->query('page');
        if (is_numeric($page) && (int) $page > 1) {
            $params['page'] = (int) $page;
        }

        return $params;
    }
}
