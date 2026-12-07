/**
 * Where a book can be bought, borrowed, or heard (spec decision 33).
 *
 * The links are searches built from the book's own fields, never stored
 * addresses, so they cannot go stale and need no lookups. A print ISBN finds
 * that exact edition, so it is used where print is sold or catalogued. Ebook
 * and audiobook editions carry their own ISBNs, so those searches use the
 * title and first author instead.
 */

export type WhereToGetLink = { label: string; href: string };

export type WhereToGetGroup = { heading: string; links: WhereToGetLink[] };

type BookFields = { title: string; authors: string[]; isbn: string | null };

export function whereToGet({
    title,
    authors,
    isbn,
}: BookFields): WhereToGetGroup[] {
    const words = [title, authors[0]].filter(Boolean).join(' ');
    const byTitle = encodeURIComponent(words);
    const byEdition = encodeURIComponent(isbn ?? words);

    return [
        {
            heading: 'Buy',
            links: [
                {
                    label: 'Amazon',
                    href: `https://www.amazon.com/s?k=${byEdition}&i=stripbooks`,
                },
                {
                    label: 'Barnes & Noble',
                    href: `https://www.barnesandnoble.com/s/${byEdition}`,
                },
                {
                    label: 'Bookshop.org',
                    href: `https://bookshop.org/search?keywords=${byEdition}`,
                },
                {
                    // Used copies come in many editions, so search by title.
                    label: 'Half Price Books',
                    href: `https://www.hpb.com/search?q=${byTitle}`,
                },
            ],
        },
        {
            heading: 'Borrow',
            links: [
                {
                    label: 'A library (WorldCat)',
                    href: `https://search.worldcat.org/search?q=${byEdition}`,
                },
                {
                    label: 'Libby and OverDrive',
                    href: `https://www.overdrive.com/search?q=${byTitle}`,
                },
            ],
        },
        {
            heading: 'Ebook and audio',
            links: [
                {
                    label: 'Kindle',
                    href: `https://www.amazon.com/s?k=${byTitle}&i=digital-text`,
                },
                {
                    label: 'Libro.fm',
                    href: `https://libro.fm/search?q=${byTitle}`,
                },
                {
                    label: 'Audible',
                    href: `https://www.audible.com/search?keywords=${byTitle}`,
                },
            ],
        },
    ];
}
