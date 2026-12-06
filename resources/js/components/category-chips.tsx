import { cn } from '@/lib/utils';

export type Chip = {
    /** The category id, or null for "All". */
    id: string | null;
    label: string;
    count: number;
};

type Props = {
    chips: Chip[];
    selectedId: string | null;
    onSelect: (id: string | null) => void;
};

// Real buttons, so the keyboard and screen readers work without extra code.
// They wrap onto more lines on a narrow screen, and each is 32px or taller.
export default function CategoryChips({ chips, selectedId, onSelect }: Props) {
    return (
        <ul aria-label="Filter by category" className="flex flex-wrap gap-2">
            {chips.map((chip) => {
                const pressed = chip.id === selectedId;

                return (
                    <li key={chip.id ?? 'all'}>
                        <button
                            type="button"
                            aria-pressed={pressed}
                            onClick={() =>
                                // Tapping the pressed chip again shows everything.
                                onSelect(pressed ? null : chip.id)
                            }
                            className={cn(
                                'min-h-8 border border-border px-3 py-1 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                                pressed
                                    ? 'bg-foreground text-background'
                                    : 'bg-background text-foreground hover:bg-muted',
                            )}
                        >
                            {chip.label}{' '}
                            <span
                                className={
                                    pressed
                                        ? 'text-background/70'
                                        : 'text-muted-foreground'
                                }
                            >
                                {chip.count}
                            </span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}
