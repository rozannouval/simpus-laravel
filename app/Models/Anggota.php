<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * @property string $id_anggota
 * @property string $nim_nip
 * @property string $nama_lengkap
 * @property string|null $email
 * @property string|null $no_telepon
 * @property string $jenis_anggota
 * @property string|null $jurusan_prodi
 * @property bool $status_aktif
 * @property Carbon|null $tanggal_daftar
 * @property string|null $rfid_tag_id
 * @property string|null $password_hash
 * @property Carbon|null $created_at
 */
class Anggota extends Authenticatable
{
    public const UPDATED_AT = null;

    protected $table = 'anggota';

    protected $primaryKey = 'id_anggota';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_anggota',
        'nim_nip',
        'nama_lengkap',
        'email',
        'no_telepon',
        'jenis_anggota',
        'jurusan_prodi',
        'status_aktif',
        'tanggal_daftar',
        'rfid_tag_id',
        'password_hash',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status_aktif' => 'boolean',
            'tanggal_daftar' => 'date',
            'password_hash' => 'hashed',
            'created_at' => 'datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    public function isAktif(): bool
    {
        return (bool) $this->status_aktif;
    }

    public function isMahasiswa(): bool
    {
        return $this->jenis_anggota === 'mahasiswa';
    }

    public function isDosen(): bool
    {
        return $this->jenis_anggota === 'dosen';
    }

    /**
     * @return HasMany<Peminjaman, $this>
     */
    public function peminjaman(): HasMany
    {
        return $this->hasMany(Peminjaman::class, 'id_anggota', 'id_anggota');
    }

    /**
     * @return HasMany<WaitingList, $this>
     */
    public function waitingList(): HasMany
    {
        return $this->hasMany(WaitingList::class, 'id_anggota', 'id_anggota');
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'id_anggota', 'id_anggota');
    }
}
