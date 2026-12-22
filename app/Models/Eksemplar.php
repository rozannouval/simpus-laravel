<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id_eksemplar
 * @property int $id_buku
 * @property string $kode_inventaris
 * @property string $kondisi
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Eksemplar extends Model
{
    protected $table = 'eksemplar';

    protected $primaryKey = 'id_eksemplar';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_buku',
        'kode_inventaris',
        'kondisi',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id_buku' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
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
     * @return HasMany<DetailPeminjaman, $this>
     */
    public function detailPeminjaman(): HasMany
    {
        return $this->hasMany(DetailPeminjaman::class, 'id_eksemplar', 'id_eksemplar');
    }
}
