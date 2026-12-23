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

    /**
     * @var list<string>
     */
    public const JENIS_KOLEKSI = [
        'buku_komputer',
        'buku_umum',
        'majalah',
        'jurnal',
        'referensi',
        'buku_digital',
    ];

    /**
     * @var array<string, string>
     */
    public const JENIS_LABELS = [
        'buku_komputer' => 'Buku Komputer',
        'buku_umum' => 'Buku Umum',
        'majalah' => 'Majalah',
        'jurnal' => 'Jurnal',
        'referensi' => 'Referensi',
        'buku_digital' => 'Buku Digital',
    ];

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

    public static function resolveCoverUrl(?string $coverImage): ?string
    {
        if ($coverImage === null) {
            return null;
        }

        $trimmed = trim($coverImage);
        if ($trimmed === '' || str_contains($trimmed, '..')) {
            return null;
        }

        $lower = strtolower($trimmed);
        foreach (['http://', 'https://', '//', 'data:', 'javascript:'] as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return null;
            }
        }

        if (str_starts_with($trimmed, '/storage/')) {
            return $trimmed;
        }

        return '/storage/'.ltrim($trimmed, '/');
    }

    public function coverUrl(): ?string
    {
        return self::resolveCoverUrl($this->cover_image);
    }

    public function kodeQr(): string
    {
        return 'SIMPUS:BOOK:'.$this->id_buku;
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
