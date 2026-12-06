import { Head, Link, usePage } from '@inertiajs/react';
import { home } from '@/routes';
import type { components } from '@/types/api';

type Props = {
    book: components['schemas']['BookDocument'];
    categories: components['schemas']['CategoryCollection'];
    depthLevel: { data: components['schemas']['DepthLevelResource'] };
};

// The reader's own time zone, so "added" is the day it was for them. Pages
// are rendered in the browser only, so there is no server copy to disagree.
const dateFormat = new Intl.DateTimeFormat('en-US', { dateStyle: 'long' });

export default function Book({ book, categories, depthLevel }: Props) {
    const { appVersion } = usePage().props;
    const { title, authors, isbn, coverUrl, status, addedAt } =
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
                        href={home()}
                        className="font-serif text-lg underline-offset-4 hover:underline focus-visible:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                    >
                        Back to the shelf
                    </Link>
                </nav>
                <article className="mt-8 sm:flex sm:items-start sm:gap-8">
                    <div className="aspect-[2/3] w-40 shrink-0 overflow-hidden border border-border bg-muted">
                        {coverUrl ? (
                            <img
                                src={coverUrl}
                                alt=""
                                referrerPolicy="no-referrer"
                                className="size-full object-cover"
                            />
                        ) : (
                            <div
                                aria-hidden="true"
                                className="flex size-full items-center justify-center font-serif text-6xl text-muted-foreground"
                            >
                                {Array.from(title)[0]?.toUpperCase()}
                            </div>
                        )}
                    </div>
                    <div className="mt-6 min-w-0 sm:mt-0">
                        <h1 className="font-serif text-4xl leading-tight font-medium tracking-tight text-pretty">
                            {title}
                        </h1>
                        {authors.length > 0 && (
                            <p className="mt-2 font-serif text-xl text-muted-foreground">
                                {authors.join(', ')}
                            </p>
                        )}
                        <div className="mt-6">
                            <p className="font-serif text-xl font-medium">
                                {level.label}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {level.description}
                            </p>
                        </div>
                        {categories.data.length > 0 && (
                            <ul className="mt-6 flex flex-wrap gap-2">
                                {categories.data.map((category) => (
                                    <li
                                        key={category.id}
                                        className="border border-border px-2 py-0.5 text-xs text-muted-foreground"
                                    >
                                        {category.attributes.name}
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
                    </div>
                </article>
            </main>
            <footer className="pb-4 text-center text-xs text-muted-foreground">
                v{appVersion}
            </footer>
        </>
    );
}
