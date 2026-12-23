<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;

/**
 * @deprecated Tabel pengguna_internal dipertahankan hanya untuk keamanan rollback selama transisi
 *             ke satu tabel anggota (jenis_anggota + role). Jangan gunakan model ini pada fitur baru.
 *
 * @property string $id_pengguna
 * @property string $nip
 * @property string $nama_lengkap
 * @property string $email
 * @property string|null $no_telepon
 * @property string $role
 * @property string $password_hash
 * @property bool $status_aktif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PenggunaInternal extends Authenticatable
{
    protected $table = 'pengguna_internal';

    protected $primaryKey = 'id_pengguna';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_pengguna',
        'nip',
        'nama_lengkap',
        'email',
        'no_telepon',
        'role',
        'password_hash',
        'status_aktif',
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
            'password_hash' => 'hashed',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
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

    public function isPetugas(): bool
    {
        return $this->role === 'petugas';
    }

    public function isPimpinan(): bool
    {
        return $this->role === 'pimpinan';
    }

    /**
     * @return HasMany<Peminjaman, $this>
     */
    public function peminjamanDilayani(): HasMany
    {
        return $this->hasMany(Peminjaman::class, 'petugas_id', 'id_pengguna');
    }

    /**
     * @return HasMany<DetailPeminjaman, $this>
     */
    public function detailDiperiksa(): HasMany
    {
        return $this->hasMany(DetailPeminjaman::class, 'petugas_kembali_id', 'id_pengguna');
    }

    /**
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'id_pengguna_internal', 'id_pengguna');
    }
}
