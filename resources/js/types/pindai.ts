import type { JenisAnggota } from '@/types/auth';
import type { JenisKoleksi } from '@/types/katalog';

export type RingkasanAturanPinjam = {
    jenis_anggota: JenisAnggota;
    tanggal_pinjam: string;
    tanggal_pinjam_label: string;
    tanggal_kembali_rencana: string;
    tanggal_kembali_label: string;
    durasi_label: string;
    kuota_maks: number;
    pinjaman_aktif: number;
    sisa_kuota: number;
    tunggakan_denda: number;
    tarif_denda_per_hari: number;
    maks_perpanjangan: number;
    adalah_simulasi_semester: boolean;
    zona_waktu: string;
};

export type PindaiBukuItem = {
    id_buku: number;
    kode_qr: string;
    judul: string;
    pengarang: string;
    isbn: string | null;
    jenis_koleksi: JenisKoleksi;
    jenis_label: string;
    lokasi_rak: string | null;
    jumlah_eksemplar: number;
    tersedia: number;
    cover_image: string | null;
};

export type StatusKelayakanPindai =
    | 'layak'
    | 'stok_habis'
    | 'baca_di_tempat'
    | 'digital'
    | 'kuota_penuh'
    | 'tunggakan'
    | 'stok_tidak_valid'
    | 'nonaktif';

export type PindaiCariResponse =
    | {
          ok: true;
          buku: PindaiBukuItem;
          kelayakan: {
              layak: boolean;
              status: StatusKelayakanPindai;
              alasan: string[];
          };
          ringkasan_aturan: RingkasanAturanPinjam;
      }
    | {
          ok: false;
          duplikat?: boolean;
          kode_kesalahan: string;
          pesan: string;
      };

export type PindaiPratinjauResponse =
    | {
          ok: true;
          jumlah_buku: number;
          items: PindaiBukuItem[];
          ringkasan_aturan: RingkasanAturanPinjam;
          siap_konfirmasi: boolean;
          catatan_tahap: string;
          konfirmasi_token: string;
          id_transaksi_pratinjau: string;
      }
    | {
          ok: false;
          alasan: string[];
          ringkasan_aturan?: RingkasanAturanPinjam;
      };

export type PindaiKonfirmasiResponse =
    | {
          ok: true;
          idempotent: boolean;
          id_transaksi: string;
          bukti_url: string;
          jumlah_buku: number;
      }
    | {
          ok: false;
          kode_kesalahan: string;
          alasan: string[];
          ringkasan_aturan?: RingkasanAturanPinjam;
      };
