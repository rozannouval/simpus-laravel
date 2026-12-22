<?php

namespace App\Http\Requests\Petugas;

use App\Models\Anggota;
use App\Models\PenggunaInternal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateAnggotaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('internal');
        $anggota = $this->route('anggota');

        if (! $actor instanceof PenggunaInternal || ! $anggota instanceof Anggota) {
            return false;
        }

        return Gate::forUser($actor)->allows('update', $anggota);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $anggota = $this->route('anggota');
        $anggotaId = $anggota instanceof Anggota ? $anggota->id_anggota : '';

        return [
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'email' => [
                'nullable',
                'email',
                'max:100',
                Rule::unique('anggota', 'email')->ignore($anggotaId, 'id_anggota'),
            ],
            'no_telepon' => ['nullable', 'string', 'max:15'],
            'jurusan_prodi' => ['nullable', 'string', 'max:50'],
            // Sensitive fields must only change via official BAAK sync or dedicated audited actions
            'id_anggota' => ['prohibited'],
            'nim_nip' => ['prohibited'],
            'jenis_anggota' => ['prohibited'],
            'status_aktif' => ['prohibited'],
            'tanggal_daftar' => ['prohibited'],
            'password_hash' => ['prohibited'],
            'rfid_tag_id' => ['prohibited'],
            'role' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $sensitiveMessage = 'Bidang sensitif ini hanya dapat diubah melalui sumber resmi BAAK atau alur khusus yang diaudit.';

        return [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'nama_lengkap.max' => 'Nama lengkap maksimal 100 karakter.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 100 karakter.',
            'email.unique' => 'Email sudah digunakan oleh anggota lain.',
            'no_telepon.max' => 'Nomor telepon maksimal 15 karakter.',
            'jurusan_prodi.max' => 'Program studi maksimal 50 karakter.',
            'id_anggota.prohibited' => $sensitiveMessage,
            'nim_nip.prohibited' => $sensitiveMessage,
            'jenis_anggota.prohibited' => $sensitiveMessage,
            'status_aktif.prohibited' => $sensitiveMessage,
            'tanggal_daftar.prohibited' => $sensitiveMessage,
            'password_hash.prohibited' => $sensitiveMessage,
            'rfid_tag_id.prohibited' => $sensitiveMessage,
            'role.prohibited' => $sensitiveMessage,
        ];
    }
}
