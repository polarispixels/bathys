import { Head, Link, usePage } from '@inertiajs/react';
import BookCover from '@/components/book-cover';
import DepthPicker from '@/components/depth-picker';
import SiteFooter from '@/components/site-footer';
import { whereToGet } from '@/lib/where-to-get';
import { home } from '@/routes';
import type { components } from '@/types/api';

type Props = {
    book: components['schemas']['BookDocument'];
    categories: components['schemas']['CategoryCollection'];
    depthLevel: { data: components['schemas']['DepthLevelResource'] };
    depthLevels: components['schemas']['DepthLevelCollection'];
    // The contract's inspectionalNotes and readingNotes, already turned into safe HTML by the server.
    inspectionalNotesHtml: string | null;
    readingNotesHtml: string | null;
};

// The reader's own time zone, so "added" is the day it was for them. Pages
// are rendered in the browser only, so there is no server copy to disagree.
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long' });

export default function Book({
    book,
    categories,
    depthLevel,
    depthLevels,
    inspectionalNotesHtml,
    readingNotesHtml,
}: Props) {
    const { auth } = usePage().props;
    const { title, authors, isbn, coverUrl, status, summary, addedAt } =
        book.data.attributes;
    const level = depthLevel.data.attributes;
    const added = new Date(addedAt);

    const facts: { label: string; value: string }[] = [];

    if (isbn) {
        facts.push({ label: 'ISBN', value: isbn });
    }

    facts.push({
        label: 'Status',
        value: status === 'shelf' ? 'On the shelf' : 'Wanted',
    });

    if (!Number.isNaN(added.getTime())) {
        facts.push({ label: 'Added', value: dateFormat.format(added) });
    }

    return (
        <>
            <Head title={title} />
            <main className="mx-auto min-h-screen max-w-2xl bg-background px-6 pt-8 pb-16 text-foreground">
                <nav className="border-b border-border pb-4">
                    <Link
                        href={
                            status === 'wanted'
                                ? home({ query: { status: 'wanted' } })
                                : home()
                        }
                        className="font-serif text-lg underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                    >
                        {status === 'wanted'
                            ? 'Back to the wishlist'
                            : 'Back to the shelf'}
                    </Link>
                </nav>
                <article className="mt-8 sm:flex sm:items-start sm:gap-8">
                    <BookCover title={title} coverUrl={coverUrl} size="large" />
                    <div className="mt-6 min-w-0 sm:mt-0">
                        <h1 className="font-serif text-4xl leading-tight font-medium tracking-tight text-pretty">
                            {title}
                        </h1>
                        {authors.length > 0 && (
                            <p className="mt-2 font-serif text-xl text-muted-foreground">
                                {authors.join(', ')}
                            </p>
                        )}
                        {auth.user ? (
                            <DepthPicker
                                bookId={book.data.id}
                                levels={depthLevels}
                                current={level.value}
                            />
                        ) : (
                            <div className="mt-6">
                                <p className="font-serif text-xl font-medium">
                                    {level.label}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {level.description}
                                </p>
                            </div>
                        )}
                        {summary && (
                            <div className="mt-6">
                                {/* Shown as text: React escapes it, and the line breaks are kept. */}
                                <p className="font-serif text-lg leading-snug text-pretty whitespace-pre-line">
                                    {summary}
                                </p>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Summary drafted by Claude.
                                </p>
                            </div>
                        )}
                        {categories.data.length > 0 && (
                            <ul className="mt-6 flex flex-wrap gap-2">
                                {categories.data.map((category) => (
                                    <li key={category.id}>
                                        <Link
                                            href={home({
                                                query: {
                                                    category: category.id,
                                                },
                                            })}
                                            className="inline-block border border-border px-2 py-0.5 text-xs text-muted-foreground hover:bg-muted focus-visible:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            {category.attributes.name}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <dl className="mt-8 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 border-t border-border pt-4 text-sm">
                            {facts.map((fact) => (
                                <div key={fact.label} className="contents">
                                    <dt className="text-muted-foreground">
                                        {fact.label}
                                    </dt>
                                    <dd>{fact.value}</dd>
                                </div>
                            ))}
                        </dl>
                        <section
                            aria-labelledby="where-to-get"
                            className="mt-8 border-t border-border pt-4"
                        >
                            <h2
                                id="where-to-get"
                                className="font-serif text-xl font-medium"
                            >
                                Where to get it
                            </h2>
                            {whereToGet({ title, authors, isbn }).map(
                                (group) => (
                                    <div key={group.heading} className="mt-3">
                                        <h3 className="text-xs text-muted-foreground">
                                            {group.heading}
                                        </h3>
                                        <ul className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                                            {group.links.map((link) => (
                                                <li key={link.label}>
                                                    <a
                                                        href={link.href}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="underline underline-offset-4 hover:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                                    >
                                                        {link.label}
                                                    </a>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ),
                            )}
                        </section>
                    </div>
                </article>
                {inspectionalNotesHtml && (
                    <section
                        aria-labelledby="inspectional-notes"
                        className="mt-12 border-t border-border pt-8"
                    >
                        <h2
                            id="inspectional-notes"
                            className="font-serif text-3xl font-medium tracking-tight"
                        >
                            Inspectional notes
                        </h2>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Drafted by Claude: what an inspectional read tells
                            you, in Adler's sense.
                        </p>
                        {/* Safe to inject: the server strips raw HTML and unsafe links before it gets here. */}
                        <div
                            className="prose mt-6 max-w-none font-serif prose-headings:font-medium prose-table:text-sm"
                            dangerouslySetInnerHTML={{
                                __html: inspectionalNotesHtml,
                            }}
                        />
                    </section>
                )}
                {readingNotesHtml && (
                    <section
                        aria-labelledby="analytical-notes"
                        className="mt-12 border-t border-border pt-8"
                    >
                        <h2
                            id="analytical-notes"
                            className="font-serif text-3xl font-medium tracking-tight"
                        >
                            Analytical notes
                        </h2>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Drafted with Claude, following Adler's How to Read a
                            Book.
                        </p>
                        {/* Safe to inject: the server strips raw HTML and unsafe links before it gets here. */}
                        <div
                            className="prose mt-6 max-w-none font-serif prose-headings:font-medium prose-table:text-sm"
                            dangerouslySetInnerHTML={{
                                __html: readingNotesHtml,
                            }}
                        />
                    </section>
                )}
            </main>
            <SiteFooter />
        </>
    );
}
