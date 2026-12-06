import { Link, usePage } from '@inertiajs/react';
import { login, logout } from '@/routes';

// The footer of the public pages (shelf and book): the release, and the way in or out.
export default function SiteFooter() {
    const { appVersion, auth } = usePage().props;

    return (
        <footer className="flex items-center justify-center gap-3 pb-4 text-xs text-muted-foreground">
            <span>v{appVersion}</span>
            {auth.user ? (
                <>
                    <span>{auth.user.name}</span>
                    <Link
                        href={logout()}
                        as="button"
                        className="underline underline-offset-2 hover:text-foreground"
                    >
                        Sign out
                    </Link>
                </>
            ) : (
                <Link
                    href={login()}
                    className="underline underline-offset-2 hover:text-foreground"
                >
                    Sign in
                </Link>
            )}
        </footer>
    );
}
