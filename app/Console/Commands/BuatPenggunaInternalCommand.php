<?php

namespace App\Console\Commands;

use App\Models\Anggota;
use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BuatPenggunaInternalCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'simpus:buat-pengguna-internal
        {--nip= : NIP pegawai atau dosen}
        {--nama= : Nama lengkap}
        {--email= : Email akun}
        {--telepon= : Nomor telepon opsional}
        {--jenis=pegawai : Kategori civitas (pegawai atau dosen)}
        {--role= : Role (petugas atau pimpinan)}
        {--password= : Kata sandi minimal 8 karakter}
        {--aktif : Langsung aktifkan akun}';

    /**
     * @var string
     */
    protected $description = 'Provisi akun petugas/pimpinan pada tabel anggota terpadu secara administratif dan teraudit';

    public function handle(): int
    {
        $nip = $this->readStringOption('nip', 'NIP pegawai/dosen');
        $nama = $this->readStringOption('nama', 'Nama lengkap');
        $email = $this->readStringOption('email', 'Email akun');
        $teleponRaw = $this->option('telepon');
        $telepon = is_string($teleponRaw) && trim($teleponRaw) !== '' ? trim($teleponRaw) : null;
        $jenisRaw = $this->option('jenis');
        $jenisValue = is_string($jenisRaw) && trim($jenisRaw) !== '' ? strtolower(trim($jenisRaw)) : 'pegawai';
        $role = $this->option('role');
        $roleValue = is_string($role) && trim($role) !== ''
            ? trim($role)
            : $this->choice('Pilih role', ['petugas', 'pimpinan'], 0);
        $passwordRaw = $this->option('password');
        $password = is_string($passwordRaw) && $passwordRaw !== ''
            ? $passwordRaw
            : (string) $this->secret('Kata sandi (minimal 8 karakter)');
        $aktif = (bool) $this->option('aktif');

        $validator = Validator::make([
            'nim_nip' => $nip,
            'nama_lengkap' => $nama,
            'email' => $email,
            'no_telepon' => $telepon,
            'jenis_anggota' => $jenisValue,
            'role' => $roleValue,
            'password' => $password,
        ], [
            'nim_nip' => ['required', 'string', 'max:20', 'unique:anggota,nim_nip'],
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', 'unique:anggota,email'],
            'no_telepon' => ['nullable', 'string', 'max:15'],
            'jenis_anggota' => ['required', 'string', 'in:pegawai,dosen'],
            'role' => ['required', 'string', 'in:petugas,pimpinan'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $prefix = $roleValue === 'pimpinan' ? 'PMP-' : 'PTG-';
        $idAnggota = $this->generateUniqueId($prefix);

        $akun = DB::transaction(function () use ($idAnggota, $nip, $nama, $email, $telepon, $jenisValue, $roleValue, $password, $aktif): Anggota {
            $created = Anggota::query()->create([
                'id_anggota' => $idAnggota,
                'nim_nip' => $nip,
                'nama_lengkap' => $nama,
                'email' => $email,
                'no_telepon' => $telepon,
                'jenis_anggota' => $jenisValue,
                'jurusan_prodi' => null,
                'role' => $roleValue,
                'password_hash' => Hash::make($password),
                'status_aktif' => $aktif,
                'tanggal_daftar' => Carbon::now('Asia/Jakarta')->toDateString(),
            ]);

            AuditLog::query()->create([
                'id_anggota' => $created->id_anggota,
                'id_pengguna_internal' => $created->id_anggota,
                'aksi' => 'provisi_pengguna_internal',
                'deskripsi' => 'Provisi akun internal melalui CLI administratif (jenis='.$created->jenis_anggota.', role='.$created->role.', aktif='.($aktif ? 'ya' : 'tidak').')',
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => 'cli',
            ]);

            return $created;
        });

        $this->info('Akun internal berhasil dibuat pada tabel anggota.');
        $this->line('ID: '.$akun->id_anggota);
        $this->line('NIP: '.$akun->nim_nip);
        $this->line('Jenis: '.$akun->jenis_anggota);
        $this->line('Role: '.$akun->role);
        $this->line('Status: '.($akun->isAktif() ? 'aktif' : 'nonaktif'));

        return self::SUCCESS;
    }

    private function readStringOption(string $option, string $label): string
    {
        $value = $this->option($option);

        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return trim((string) $this->ask($label));
    }

    private function generateUniqueId(string $prefix): string
    {
        do {
            $candidate = $prefix.strtoupper(Str::random(8));
        } while (Anggota::query()->whereKey($candidate)->exists());

        return $candidate;
    }
}
