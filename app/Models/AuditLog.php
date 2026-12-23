<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_log
 * @property string|null $id_anggota
 * @property string|null $aksi
 * @property string|null $deskripsi
 * @property Carbon|null $timestamp
 * @property string|null $ip_address
 * @property string|null $id_pengguna_internal
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'audit_log';

    protected $primaryKey = 'id_log';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_anggota',
        'aksi',
        'deskripsi',
        'timestamp',
        'ip_address',
        'id_pengguna_internal',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'timestamp' => 'datetime',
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
    public function aktor(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'id_pengguna_internal', 'id_anggota');
    }

    /**
     * @deprecated Gunakan relasi aktor() untuk mengakses pelaku pada tabel anggota terpadu.
     *
     * @return BelongsTo<Anggota, $this>
     */
    public function penggunaInternal(): BelongsTo
    {
        return $this->belongsTo(Anggota::class, 'id_pengguna_internal', 'id_anggota');
    }
}
