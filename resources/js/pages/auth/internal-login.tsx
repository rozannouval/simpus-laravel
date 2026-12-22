import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/internal/login';

type Props = {
    status?: string;
};

export default function InternalLogin({ status }: Props) {
    return (
        <>
            <Head title="Masuk Internal" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <div className="flex flex-col gap-5">
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="nip">NIP Pegawai</Label>
                            <Input
                                id="nip"
                                type="text"
                                name="nip"
                                required
                                autoFocus
                                autoComplete="username"
                                inputMode="numeric"
                                aria-invalid={Boolean(errors.nip)}
                                placeholder="Masukkan NIP petugas atau pimpinan"
                            />
                            <InputError message={errors.nip} />
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="password">Kata sandi</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="current-password"
                                aria-invalid={Boolean(errors.password)}
                                placeholder="Masukkan kata sandi"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                            data-test="internal-login-button"
                        >
                            {processing && <Spinner data-icon="inline-start" />}
                            Masuk Internal
                        </Button>

                        <p className="rounded-md border border-border bg-muted/60 px-3 py-2.5 text-center text-xs leading-relaxed text-muted-foreground">
                            Portal ini khusus petugas dan pimpinan perpustakaan
                            dengan akun internal aktif.
                        </p>

                        <div className="text-center">
                            <Link
                                href={login()}
                                className="text-xs font-medium text-muted-foreground underline-offset-4 transition-colors hover:text-foreground hover:underline focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                Masuk sebagai Anggota (Mahasiswa / Dosen)
                            </Link>
                        </div>
                    </div>
                )}
            </Form>

            {status && (
                <div className="text-center text-sm font-medium text-status-available-fg">
                    {status}
                </div>
            )}
        </>
    );
}

InternalLogin.layout = {
    title: 'Masuk Portal Internal',
    description: 'Khusus petugas dan pimpinan perpustakaan STMIK-MI',
};
