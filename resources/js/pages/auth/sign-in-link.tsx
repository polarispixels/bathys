import { Form, Head } from '@inertiajs/react';
import SignInLinkController from '@/actions/App/Http/Controllers/Auth/SignInLinkController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    token: string;
};

export default function SignInLink({ token }: Props) {
    return (
        <>
            <Head title="Sign in with a link" />

            <Form
                {...SignInLinkController.store.form(token)}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <p className="text-center text-sm text-muted-foreground">
                            Press the button to sign in. This link works once.
                        </p>

                        <InputError
                            message={errors.token}
                            className="text-center"
                        />

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Sign in
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

SignInLink.layout = {
    title: 'Sign in to Bathys',
    description: 'Use your one-time link',
};
