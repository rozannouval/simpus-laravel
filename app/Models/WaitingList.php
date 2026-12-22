<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_waitlist
 * @property int $id_buku
 * @property string $id_anggota
 * @property Carbon|null $tanggal_request
 * @property string $status
 * @property Carbon|null $waktu_notifikasi
 * @property Carbon|null $batas_pengambilan
 */
class WaitingList extends Model
{
    public $timestamps = false;

    protected $table = 'waiting_list';

    protected $primaryKey = 'id_waitlist';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_buku',
        'id_anggota',
        'tanggal_request',
        'status',
        'waktu_notifikasi',
        'batas_pengambilan',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_request' => 'date',
            'waktu_notifikasi' => 'datetime',
            'batas_pengambilan' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Koleksi, $this>
     */
    public function koleksi(): BelongsTo
    {
        return $this->belongsTo(Koleksi::class, 'id_buku', 'id_buku');
    }

    /**
     * @return BelongsTo<Anggota, $this>
     */
    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'id_anggota', 'id_anggota');
    }
}
