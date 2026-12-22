import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login as internalLogin } from '@/routes/internal';
import { store } from '@/routes/login';

type Props = {
    status?: string;
};

export default function Login({ status }: Props) {
    return (
        <>
            <Head title="Masuk" />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => (
                    <div className="flex flex-col gap-5">
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="nim_nip">NIM atau NIP</Label>
                            <Input
                                id="nim_nip"
                                type="text"
                                name="nim_nip"
                                required
                                autoFocus
                                autoComplete="username"
                                inputMode="numeric"
                                aria-invalid={Boolean(errors.nim_nip)}
                                placeholder="Masukkan NIM atau NIP"
                            />
                            <InputError message={errors.nim_nip} />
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
                            data-test="login-button"
                        >
                            {processing && <Spinner data-icon="inline-start" />}
                            Masuk
                        </Button>

                        <p className="rounded-md border border-border bg-muted/60 px-3 py-2.5 text-center text-xs leading-relaxed text-muted-foreground">
                            Belum memiliki akses atau lupa kata sandi? Hubungi
                            petugas perpustakaan STMIK-MI dengan membawa kartu
                            identitas kampus.
                        </p>

                        <div className="text-center">
                            <Link
                                href={internalLogin()}
                                className="text-xs font-medium text-muted-foreground underline-offset-4 transition-colors hover:text-foreground hover:underline focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                Petugas atau Pimpinan? Masuk portal internal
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

Login.layout = {
    title: 'Masuk ke SiMPus',
    description: 'Gunakan NIM atau NIP serta kata sandi akun perpustakaan Anda',
};
