<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_detail
 * @property string $id_transaksi
 * @property int $id_buku
 * @property string $kondisi_buku
 * @property int $id_eksemplar
 * @property Carbon|null $tanggal_kembali_aktual
 * @property string $status_detail
 * @property string|null $petugas_kembali_id
 */
class DetailPeminjaman extends Model
{
    public $timestamps = false;

    protected $table = 'detail_peminjaman';

    protected $primaryKey = 'id_detail';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_transaksi',
        'id_buku',
        'kondisi_buku',
        'id_eksemplar',
        'tanggal_kembali_aktual',
        'status_detail',
        'petugas_kembali_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id_buku' => 'integer',
            'id_eksemplar' => 'integer',
            'tanggal_kembali_aktual' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Peminjaman, $this>
     */
    public function peminjaman(): BelongsTo
    {
        return $this->belongsTo(Peminjaman::class, 'id_transaksi', 'id_transaksi');
    }

    /**
     * @return BelongsTo<Koleksi, $this>
     */
    public function koleksi(): BelongsTo
    {
        return $this->belongsTo(Koleksi::class, 'id_buku', 'id_buku');
    }

    /**
     * @return BelongsTo<Eksemplar, $this>
     */
    public function eksemplar(): BelongsTo
    {
        return $this->belongsTo(Eksemplar::class, 'id_eksemplar', 'id_eksemplar');
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function petugasKembali(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'petugas_kembali_id', 'id_anggota');
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function petugasPengembalian(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'petugas_kembali_id', 'id_anggota');
    }
}
