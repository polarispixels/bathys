import { router } from '@inertiajs/react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { update } from '@/routes/books/depth';
import type { components } from '@/types/api';

type Props = {
    bookId: string;
    levels: components['schemas']['DepthLevelCollection'];
    current: number;
};

// The six levels as a list of buttons. The current one is marked three ways
// (aria-pressed, a check, a heavier border), so it never relies on color alone.
export default function DepthPicker({ bookId, levels, current }: Props) {
    const [saving, setSaving] = useState(false);

    const choose = (value: number) => {
        // Choosing the level the book is already at asks nothing of the server.
        if (saving || value === current) {
            return;
        }

        router.visit(update(bookId), {
            data: { depth: value },
            preserveScroll: true,
            // Keep this component mounted, so keyboard focus stays on the
            // button that was pressed.
            preserveState: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
        });
    };

    return (
        <section aria-labelledby="depth-heading" className="mt-6">
            <h2 id="depth-heading" className="font-serif text-xl font-medium">
                Depth
            </h2>
            <ul className="mt-2 space-y-2">
                {levels.data.map((level) => {
                    const { value, label, description } = level.attributes;
                    const pressed = value === current;

                    return (
                        <li key={level.id}>
                            <button
                                type="button"
                                aria-pressed={pressed}
                                aria-disabled={saving}
                                onClick={() => choose(value)}
                                className={cn(
                                    'flex min-h-14 w-full items-start gap-3 border px-3 py-2 text-left hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-disabled:cursor-wait aria-disabled:opacity-60',
                                    pressed
                                        ? 'border-2 border-foreground bg-muted'
                                        : 'border-border',
                                )}
                            >
                                <span
                                    aria-hidden="true"
                                    className="mt-0.5 w-4 shrink-0 font-serif text-lg leading-none"
                                >
                                    {pressed ? '✓' : ''}
                                </span>
                                <span className="min-w-0">
                                    <span className="block font-serif text-lg leading-snug font-medium">
                                        {label}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {description}
                                    </span>
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </section>
    );
}
