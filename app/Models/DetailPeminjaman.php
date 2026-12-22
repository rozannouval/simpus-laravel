<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id_detail
 * @property string $id_transaksi
 * @property int $id_buku
 * @property string $kondisi_buku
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
    ];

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
}
