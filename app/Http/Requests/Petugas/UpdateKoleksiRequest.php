<?php

namespace App\Http\Requests\Petugas;

use App\Models\Koleksi;
use App\Models\PenggunaInternal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateKoleksiRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user('internal');
        $koleksi = $this->route('koleksi');

        if (! $actor instanceof PenggunaInternal || ! $koleksi instanceof Koleksi) {
            return false;
        }

        return Gate::forUser($actor)->allows('update', $koleksi);
    }

    protected function prepareForValidation(): void
    {
        $nullableStrings = [
            'isbn',
            'pengarang',
            'penerbit',
            'kategori',
            'lokasi_rak',
            'sinopsis',
            'rfid_tag_id',
        ];

        $merged = [];
        foreach ($nullableStrings as $field) {
            if ($this->has($field)) {
                $value = trim((string) $this->input($field));
                $merged[$field] = $value === '' ? null : $value;
            }
        }

        if ($this->has('tahun_terbit') && trim((string) $this->input('tahun_terbit')) === '') {
            $merged['tahun_terbit'] = null;
        }

        $jenis = (string) $this->input('jenis_koleksi', '');
        if ($jenis === 'buku_digital') {
            $merged['jumlah_eksemplar'] = 0;
            $merged['tersedia'] = 0;
            $merged['lokasi_rak'] = null;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $koleksi = $this->route('koleksi');
        $idBuku = $koleksi instanceof Koleksi ? $koleksi->id_buku : 0;
        $maxYear = (int) date('Y') + 1;

        return [
            'judul' => ['required', 'string', 'max:200'],
            'pengarang' => ['nullable', 'string', 'max:100'],
            'penerbit' => ['nullable', 'string', 'max:100'],
            'isbn' => ['nullable', 'string', 'max:20'],
            'tahun_terbit' => ['nullable', 'integer', 'min:1901', 'max:'.$maxYear],
            'jenis_koleksi' => ['required', 'string', Rule::in(Koleksi::JENIS_KOLEKSI)],
            'kategori' => ['nullable', 'string', 'max:50'],
            'jumlah_eksemplar' => ['required', 'integer', 'min:0', 'max:9999'],
            'tersedia' => ['required', 'integer', 'min:0', 'lte:jumlah_eksemplar'],
            'lokasi_rak' => ['nullable', 'string', 'max:20'],
            'sinopsis' => ['nullable', 'string', 'max:5000'],
            'rfid_tag_id' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('koleksi', 'rfid_tag_id')->ignore($idBuku, 'id_buku'),
            ],
            'cover' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'hapus_sampul' => ['nullable', 'boolean'],
            'id_buku' => ['prohibited'],
            'digital_file_path' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'judul.required' => 'Judul koleksi wajib diisi.',
            'judul.max' => 'Judul koleksi maksimal 200 karakter.',
            'pengarang.max' => 'Nama pengarang maksimal 100 karakter.',
            'penerbit.max' => 'Nama penerbit maksimal 100 karakter.',
            'isbn.max' => 'ISBN maksimal 20 karakter.',
            'tahun_terbit.integer' => 'Tahun terbit harus berupa angka.',
            'tahun_terbit.min' => 'Tahun terbit minimal 1901.',
            'tahun_terbit.max' => 'Tahun terbit melebihi batas yang diizinkan.',
            'jenis_koleksi.required' => 'Jenis koleksi wajib dipilih.',
            'jenis_koleksi.in' => 'Jenis koleksi tidak valid.',
            'kategori.max' => 'Kategori maksimal 50 karakter.',
            'jumlah_eksemplar.required' => 'Jumlah eksemplar wajib diisi.',
            'jumlah_eksemplar.integer' => 'Jumlah eksemplar harus berupa angka bulat.',
            'jumlah_eksemplar.min' => 'Jumlah eksemplar tidak boleh negatif.',
            'jumlah_eksemplar.max' => 'Jumlah eksemplar maksimal 9.999.',
            'tersedia.required' => 'Stok tersedia wajib diisi.',
            'tersedia.integer' => 'Stok tersedia harus berupa angka bulat.',
            'tersedia.min' => 'Stok tersedia tidak boleh negatif.',
            'tersedia.lte' => 'Stok tersedia tidak boleh melebihi jumlah eksemplar.',
            'lokasi_rak.max' => 'Lokasi rak maksimal 20 karakter.',
            'sinopsis.max' => 'Sinopsis maksimal 5.000 karakter.',
            'rfid_tag_id.max' => 'Kode RFID maksimal 50 karakter.',
            'rfid_tag_id.unique' => 'Kode RFID sudah digunakan oleh koleksi lain.',
            'cover.image' => 'Berkas sampul harus berupa gambar yang valid.',
            'cover.mimes' => 'Format sampul hanya mendukung JPG, JPEG, PNG, atau WebP.',
            'cover.max' => 'Ukuran berkas sampul maksimal 2 MB.',
            'id_buku.prohibited' => 'ID buku tidak dapat diubah.',
            'digital_file_path.prohibited' => 'Jalur berkas digital belum dapat diubah melalui formulir ini.',
        ];
    }
}
