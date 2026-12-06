import { Link, usePage } from '@inertiajs/react';
import { login, logout } from '@/routes';
import { edit as editSecurity } from '@/routes/security';

const linkClasses =
    'underline underline-offset-2 hover:text-foreground focus-visible:text-foreground focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring';

// The footer of the public pages (shelf and book): the release, and the way in or out.
export default function SiteFooter() {
    const { appVersion, auth } = usePage().props;

    return (
        <footer className="flex items-center justify-center gap-3 pb-4 text-xs text-muted-foreground">
            <span>v{appVersion}</span>
            {auth.user ? (
                <>
                    <Link href={editSecurity()} className={linkClasses}>
                        {auth.user.name}
                    </Link>
                    <Link href={logout()} as="button" className={linkClasses}>
                        Sign out
                    </Link>
                </>
            ) : (
                <Link href={login()} className={linkClasses}>
                    Sign in
                </Link>
            )}
        </footer>
    );
}
