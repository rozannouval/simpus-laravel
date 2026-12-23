<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id_transaksi
 * @property string $id_anggota
 * @property Carbon $tanggal_pinjam
 * @property Carbon $tanggal_kembali_rencana
 * @property Carbon|null $tanggal_kembali_aktual
 * @property string $status
 * @property int $jumlah_extend
 * @property string $total_denda
 * @property string $status_denda
 * @property string $metode_deteksi
 * @property string|null $petugas_id
 * @property Carbon|null $created_at
 */
class Peminjaman extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'peminjaman';

    protected $primaryKey = 'id_transaksi';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_transaksi',
        'id_anggota',
        'tanggal_pinjam',
        'tanggal_kembali_rencana',
        'tanggal_kembali_aktual',
        'status',
        'jumlah_extend',
        'total_denda',
        'status_denda',
        'metode_deteksi',
        'petugas_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_pinjam' => 'date',
            'tanggal_kembali_rencana' => 'date',
            'tanggal_kembali_aktual' => 'date',
            'jumlah_extend' => 'integer',
            'total_denda' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'id_anggota', 'id_anggota');
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function peminjam(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'id_anggota', 'id_anggota');
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'petugas_id', 'id_anggota');
    }

    /**
     * @return HasMany<DetailPeminjaman, $this>
     */
    public function detailPeminjaman(): HasMany
    {
        return $this->hasMany(DetailPeminjaman::class, 'id_transaksi', 'id_transaksi');
    }

    /**
     * @return HasOne<Denda, $this>
     */
    public function denda(): HasOne
    {
        return $this->hasOne(Denda::class, 'id_transaksi', 'id_transaksi');
    }
}
