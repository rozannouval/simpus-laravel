<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\PenggunaInternal;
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
        {--nip= : NIP pegawai}
        {--nama= : Nama lengkap}
        {--email= : Email pegawai}
        {--telepon= : Nomor telepon opsional}
        {--role= : Role (petugas atau pimpinan)}
        {--password= : Kata sandi minimal 8 karakter}
        {--aktif : Langsung aktifkan akun}';

    /**
     * @var string
     */
    protected $description = 'Provisi akun pengguna internal (petugas/pimpinan) secara administratif dan teraudit';

    public function handle(): int
    {
        $nip = $this->readStringOption('nip', 'NIP pegawai');
        $nama = $this->readStringOption('nama', 'Nama lengkap');
        $email = $this->readStringOption('email', 'Email pegawai');
        $teleponRaw = $this->option('telepon');
        $telepon = is_string($teleponRaw) && trim($teleponRaw) !== '' ? trim($teleponRaw) : null;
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
            'nip' => $nip,
            'nama_lengkap' => $nama,
            'email' => $email,
            'no_telepon' => $telepon,
            'role' => $roleValue,
            'password' => $password,
        ], [
            'nip' => ['required', 'string', 'max:20', 'unique:pengguna_internal,nip'],
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', 'unique:pengguna_internal,email'],
            'no_telepon' => ['nullable', 'string', 'max:15'],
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
        $idPengguna = $this->generateUniqueId($prefix);

        $pengguna = DB::transaction(function () use ($idPengguna, $nip, $nama, $email, $telepon, $roleValue, $password, $aktif): PenggunaInternal {
            $created = PenggunaInternal::query()->create([
                'id_pengguna' => $idPengguna,
                'nip' => $nip,
                'nama_lengkap' => $nama,
                'email' => $email,
                'no_telepon' => $telepon,
                'role' => $roleValue,
                'password_hash' => Hash::make($password),
                'status_aktif' => $aktif,
            ]);

            AuditLog::query()->create([
                'id_pengguna_internal' => $created->id_pengguna,
                'aksi' => 'provisi_pengguna_internal',
                'deskripsi' => 'Provisi akun internal melalui CLI administratif ('.$created->role.', aktif='.($aktif ? 'ya' : 'tidak').')',
                'timestamp' => Carbon::now('Asia/Jakarta'),
                'ip_address' => 'cli',
            ]);

            return $created;
        });

        $this->info('Akun internal berhasil dibuat.');
        $this->line('ID: '.$pengguna->id_pengguna);
        $this->line('NIP: '.$pengguna->nip);
        $this->line('Role: '.$pengguna->role);
        $this->line('Status: '.($pengguna->isAktif() ? 'aktif' : 'nonaktif'));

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
        } while (PenggunaInternal::query()->whereKey($candidate)->exists());

        return $candidate;
    }
}
