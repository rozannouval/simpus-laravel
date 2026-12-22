<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_denda
 * @property string $id_transaksi
 * @property int $jumlah_hari_terlambat
 * @property string $nominal_denda
 * @property Carbon|null $tanggal_bayar
 * @property string|null $metode_pembayaran
 * @property string $status_pembayaran
 * @property Carbon|null $created_at
 */
class Denda extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'denda';

    protected $primaryKey = 'id_denda';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_transaksi',
        'jumlah_hari_terlambat',
        'nominal_denda',
        'tanggal_bayar',
        'metode_pembayaran',
        'status_pembayaran',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah_hari_terlambat' => 'integer',
            'nominal_denda' => 'decimal:2',
            'tanggal_bayar' => 'date',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Peminjaman, $this>
     */
    public function peminjaman(): BelongsTo
    {
        return $this->belongsTo(Peminjaman::class, 'id_transaksi', 'id_transaksi');
    }
}
