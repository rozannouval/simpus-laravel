import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, BookOpen, ShieldCheck, UserRound } from 'lucide-react';
import { PageHeader } from '@/components/simpus/page-header';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import { index as katalogIndex } from '@/routes/katalog';
import { edit as profileEdit } from '@/routes/profile';
import { edit as securityEdit } from '@/routes/security';

export default function Dashboard() {
    const { auth } = usePage().props;
    const user = auth.user;

    return (
        <>
            <Head title="Beranda" />

            <div className="flex flex-col gap-6">
                <PageHeader
                    title={
                        user ? `Halo, ${user.nama_lengkap}` : 'Beranda SiMPus'
                    }
                    description={
                        user
                            ? `NIM/NIP ${user.nim_nip} · ${user.jenis_anggota === 'dosen' ? 'Dosen' : 'Mahasiswa'}`
                            : 'Layanan Perpustakaan Kampus STMIK-MI'
                    }
                    actions={
                        <Button asChild>
                            <Link href={katalogIndex()}>
                                <BookOpen data-icon="inline-start" />
                                Buka katalog
                            </Link>
                        </Button>
                    }
                />

                <div className="grid gap-4 md:grid-cols-3">
                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <BookOpen
                                    className="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                Katalog koleksi
                            </CardTitle>
                            <CardDescription>
                                Cari judul, pengarang, ISBN, jenis koleksi, dan
                                lokasi rak.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            Saat ini layar acuan katalog menggunakan data
                            sintetis hingga basis data uji tersedia.
                        </CardContent>
                        <CardFooter className="mt-auto">
                            <Button
                                variant="outline"
                                size="sm"
                                asChild
                                className="w-full"
                            >
                                <Link href={katalogIndex()}>
                                    Telusuri koleksi
                                    <ArrowRight data-icon="inline-end" />
                                </Link>
                            </Button>
                        </CardFooter>
                    </Card>

                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <UserRound
                                    className="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                Profil anggota
                            </CardTitle>
                            <CardDescription>
                                Periksa data identitas keanggotaan, prodi, dan
                                status aktif.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            Data induk bersifat baca saja. Pengajuan koreksi
                            dilakukan melalui petugas perpustakaan.
                        </CardContent>
                        <CardFooter className="mt-auto">
                            <Button
                                variant="outline"
                                size="sm"
                                asChild
                                className="w-full"
                            >
                                <Link href={profileEdit()}>
                                    Lihat profil
                                    <ArrowRight data-icon="inline-end" />
                                </Link>
                            </Button>
                        </CardFooter>
                    </Card>

                    <Card className="shadow-none">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShieldCheck
                                    className="size-4 text-primary"
                                    aria-hidden="true"
                                />
                                Keamanan akun
                            </CardTitle>
                            <CardDescription>
                                Perbarui kata sandi akun SiMPus Anda secara
                                berkala.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="text-sm text-muted-foreground">
                            Gunakan kata sandi saat ini untuk memvalidasi
                            perubahan kata sandi baru.
                        </CardContent>
                        <CardFooter className="mt-auto">
                            <Button
                                variant="outline"
                                size="sm"
                                asChild
                                className="w-full"
                            >
                                <Link href={securityEdit()}>
                                    Atur keamanan
                                    <ArrowRight data-icon="inline-end" />
                                </Link>
                            </Button>
                        </CardFooter>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: dashboard(),
        },
    ],
};
