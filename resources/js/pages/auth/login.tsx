import { Head } from '@inertiajs/react';
import PasskeyVerify from '@/components/passkey-verify';

type Props = {
    status?: string;
};

export default function Login({ status }: Props) {
    return (
        <>
            <Head title="Sign in" />

            <PasskeyVerify />

            {status && (
                <div className="mt-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Sign in to Bathys',
    description: 'Use your passkey to sign in',
};
