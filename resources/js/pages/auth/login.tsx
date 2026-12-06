import { Head } from '@inertiajs/react';
import PasskeyVerify from '@/components/passkey-verify';

export default function Login() {
    return (
        <>
            <Head title="Sign in" />

            <PasskeyVerify />
        </>
    );
}

Login.layout = {
    title: 'Sign in to Bathys',
    description: 'Use your passkey to sign in',
};
