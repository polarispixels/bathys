import { cn } from '@/lib/utils';

type Size = 'small' | 'large';

type Props = {
    title: string;
    coverUrl: string | null;
    size: Size;
};

// Fixed boxes, so a row does not jump when its image arrives. Width and
// height attributes match the box (2:3) so the browser reserves the space.
const sizes: Record<
    Size,
    { box: string; letter: string; width: number; height: number }
> = {
    small: { box: 'w-10', letter: 'text-xl', width: 40, height: 60 },
    large: { box: 'w-40', letter: 'text-6xl', width: 160, height: 240 },
};

export default function BookCover({ title, coverUrl, size }: Props) {
    const { box, letter, width, height } = sizes[size];

    return (
        <div
            className={cn(
                'aspect-[2/3] shrink-0 overflow-hidden border border-border bg-muted',
                box,
            )}
        >
            {coverUrl ? (
                <img
                    src={coverUrl}
                    alt=""
                    width={width}
                    height={height}
                    loading="lazy"
                    decoding="async"
                    referrerPolicy="no-referrer"
                    className="size-full object-cover"
                />
            ) : (
                <div
                    aria-hidden="true"
                    className={cn(
                        'flex size-full items-center justify-center font-serif text-muted-foreground',
                        letter,
                    )}
                >
                    {Array.from(title)[0]?.toUpperCase()}
                </div>
            )}
        </div>
    );
}
