import { Head, usePage } from '@inertiajs/react';
import type { components } from '@/types/api';

type Props = {
    books: components['schemas']['BookCollection'];
};

export default function Shelf({ books }: Props) {
    const { appVersion } = usePage().props;

    return (
        <>
            <Head title="Shelf" />
            <main className="mx-auto min-h-screen max-w-2xl bg-background px-6 pt-12 pb-16 text-foreground">
                <header className="border-b border-border pb-6">
                    <div className="flex items-center gap-4">
                        <img src="/icon.svg" alt="" width={48} height={48} />
                        <h1 className="font-serif text-6xl font-medium tracking-tight">
                            Bathys
                        </h1>
                    </div>
                    <p className="mt-6 font-serif text-xl leading-snug text-pretty">
                        A personal catalog of the books on the shelf and the
                        books wanted, with how deep each one has been read.
                    </p>
                </header>
                {books.data.length === 0 ? (
                    <p className="mt-8 font-serif text-lg">
                        No books on the shelf yet.
                    </p>
                ) : (
                    <ol className="divide-y divide-border border-b border-border">
                        {books.data.map((book) => (
                            <li key={book.id} className="py-4">
                                <p className="font-serif text-xl leading-snug font-medium text-pretty">
                                    {book.attributes.title}
                                </p>
                                {book.attributes.authors.length > 0 && (
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {book.attributes.authors.join(', ')}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ol>
                )}
            </main>
            <footer className="pb-4 text-center text-xs text-muted-foreground">
                v{appVersion}
            </footer>
        </>
    );
}
