<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id_buku
 * @property string|null $isbn
 * @property string $judul
 * @property string|null $pengarang
 * @property string|null $penerbit
 * @property int|null $tahun_terbit
 * @property string $jenis_koleksi
 * @property string|null $kategori
 * @property int $jumlah_eksemplar
 * @property int $tersedia
 * @property string|null $lokasi_rak
 * @property string|null $sinopsis
 * @property string|null $cover_image
 * @property string|null $rfid_tag_id
 * @property string|null $digital_file_path
 * @property Carbon|null $created_at
 */
class Koleksi extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'koleksi';

    protected $primaryKey = 'id_buku';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'isbn',
        'judul',
        'pengarang',
        'penerbit',
        'tahun_terbit',
        'jenis_koleksi',
        'kategori',
        'jumlah_eksemplar',
        'tersedia',
        'lokasi_rak',
        'sinopsis',
        'cover_image',
        'rfid_tag_id',
        'digital_file_path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tahun_terbit' => 'integer',
            'jumlah_eksemplar' => 'integer',
            'tersedia' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Eksemplar, $this>
     */
    public function eksemplar(): HasMany
    {
        return $this->hasMany(Eksemplar::class, 'id_buku', 'id_buku');
    }

    /**
     * @return HasMany<DetailPeminjaman, $this>
     */
    public function detailPeminjaman(): HasMany
    {
        return $this->hasMany(DetailPeminjaman::class, 'id_buku', 'id_buku');
    }

    /**
     * @return HasMany<WaitingList, $this>
     */
    public function waitingList(): HasMany
    {
        return $this->hasMany(WaitingList::class, 'id_buku', 'id_buku');
    }
}
