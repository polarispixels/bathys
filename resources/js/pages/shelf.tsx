import { Head, Link, router, usePage } from '@inertiajs/react';
import BookCover from '@/components/book-cover';
import SiteFooter from '@/components/site-footer';
import CategoryChips from '@/components/category-chips';
import type { Chip } from '@/components/category-chips';
import { show } from '@/routes/books';
import type { components } from '@/types/api';

type Props = {
    books: components['schemas']['BookCollection'];
    categories: components['schemas']['CategoryCollection'];
    depthLevels: components['schemas']['DepthLevelCollection'];
};

export default function Shelf({ books, categories, depthLevels }: Props) {
    const page = usePage();
    const pageUrl = page.url;

    // The address is the one source of truth, so the first render (and the
    // back button from a book page) shows the same filtered list. An id that
    // matches no category means "all", never an empty page.
    const wanted = new URLSearchParams(pageUrl.split('?')[1] ?? '').get(
        'category',
    );
    const selectedId =
        categories.data.find((category) => category.id === wanted)?.id ?? null;

    const names = new Map(
        categories.data.map((category) => [
            category.id,
            category.attributes.name,
        ]),
    );
    const depthNames = new Map(
        depthLevels.data.map((level) => [
            level.attributes.value,
            level.attributes.label,
        ]),
    );
    const categoryIdsOf = (book: (typeof books.data)[number]): string[] =>
        book.relationships.categories.data.map((link) => link.id);

    const chips: Chip[] = [
        { id: null, label: 'All', count: books.data.length },
        ...categories.data.map((category) => ({
            id: category.id,
            label: category.attributes.name,
            count: books.data.filter((book) =>
                categoryIdsOf(book).includes(category.id),
            ).length,
        })),
    ];

    const shown =
        selectedId === null
            ? books.data
            : books.data.filter((book) =>
                  categoryIdsOf(book).includes(selectedId),
              );

    // A client-side visit: the address changes, nothing is asked of the server.
    const choose = (id: string | null) => {
        router.replace({
            url: id === null ? '/' : `/?category=${encodeURIComponent(id)}`,
            preserveScroll: true,
            preserveState: true,
        });
    };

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
                {categories.data.length > 0 && books.data.length > 0 && (
                    <div className="mt-6">
                        <CategoryChips
                            chips={chips}
                            selectedId={selectedId}
                            onSelect={choose}
                        />
                        <p
                            className="mt-4 text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {selectedId === null
                                ? `Showing all ${books.data.length} books`
                                : `Showing ${shown.length} of ${books.data.length} books in ${names.get(selectedId)}`}
                        </p>
                    </div>
                )}
                {books.data.length === 0 ? (
                    <p className="mt-8 font-serif text-lg">
                        No books on the shelf yet.
                    </p>
                ) : shown.length === 0 ? (
                    <p className="mt-8 font-serif text-lg">
                        No books in this category yet.
                    </p>
                ) : (
                    <ol className="mt-2 divide-y divide-border border-b border-border">
                        {shown.map((book) => (
                            <li key={book.id}>
                                <Link
                                    href={show(book.id)}
                                    className="-mx-3 flex items-start gap-4 px-3 py-4 hover:bg-muted focus-visible:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring"
                                >
                                    <BookCover
                                        title={book.attributes.title}
                                        coverUrl={book.attributes.coverUrl}
                                        size="small"
                                    />
                                    <span className="min-w-0">
                                        <span className="block font-serif text-xl leading-snug font-medium text-pretty">
                                            {book.attributes.title}
                                        </span>
                                        {book.attributes.authors.length > 0 && (
                                            <span className="mt-1 block text-sm text-muted-foreground">
                                                {book.attributes.authors.join(
                                                    ', ',
                                                )}
                                            </span>
                                        )}
                                        {book.attributes.depth > 0 && (
                                            <span className="mt-1 block text-xs text-muted-foreground">
                                                {depthNames.get(
                                                    book.attributes.depth,
                                                )}
                                            </span>
                                        )}
                                        {categoryIdsOf(book).length > 0 && (
                                            <span className="mt-1 block text-xs text-muted-foreground">
                                                {categoryIdsOf(book)
                                                    .map(
                                                        (id) =>
                                                            names.get(id) ?? '',
                                                    )
                                                    .sort((a, b) =>
                                                        a.localeCompare(b),
                                                    )
                                                    .join(', ')}
                                            </span>
                                        )}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ol>
                )}
            </main>
            <SiteFooter />
        </>
    );
}
