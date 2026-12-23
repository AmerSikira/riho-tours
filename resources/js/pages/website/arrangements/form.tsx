import { Head } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';
import type { WebsiteContent } from '@/components/arrangements/website-content-editor';
import WebsiteContentEditor from '@/components/arrangements/website-content-editor';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';

type ArrangementOption = {
    id: string | number;
    sifra: string;
    naziv_putovanja: string;
    plan_putovanja?: string | null;
    has_website_content?: boolean;
};

type Props = {
    aranzman: ArrangementOption | null;
    websiteContent: WebsiteContent | null;
    websiteCategories: string[];
    websiteTags: string[];
    status?: string;
};

const optionLabel = (option: ArrangementOption) =>
    `${option.naziv_putovanja} (${option.sifra})`;

export default function WebsiteArrangementForm({
    aranzman,
    websiteContent,
    websiteCategories,
    websiteTags,
    status,
}: Props) {
    const [selected, setSelected] = useState(aranzman);
    const [query, setQuery] = useState(aranzman ? optionLabel(aranzman) : '');
    const [options, setOptions] = useState<ArrangementOption[]>([]);
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [searchError, setSearchError] = useState('');
    const [activeIndex, setActiveIndex] = useState(-1);
    const listId = useId();
    const editing = websiteContent !== null;
    const title = editing ? 'Uredi website aranžman' : 'Dodaj website aranžman';

    useEffect(() => {
        if (
            !open ||
            query.trim().length === 0 ||
            (selected && query === optionLabel(selected))
        ) {
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(async () => {
            setLoading(true);
            setSearchError('');

            try {
                const response = await fetch(
                    `/website/aranzmani/pretraga?q=${encodeURIComponent(query.trim())}`,
                    {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    },
                );

                if (!response.ok) {
                    throw new Error('Arrangement search failed.');
                }

                const result: { data: ArrangementOption[] } =
                    await response.json();
                setOptions(
                    result.data.filter(
                        (option) =>
                            !option.has_website_content ||
                            option.id === aranzman?.id,
                    ),
                );
                setActiveIndex(-1);
            } catch {
                if (!controller.signal.aborted) {
                    setSearchError('Pretraga nije uspjela. Pokušajte ponovo.');
                    setOptions([]);
                }
            } finally {
                if (!controller.signal.aborted) {
                    setLoading(false);
                }
            }
        }, 250);

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [query, open, selected, aranzman?.id]);

    const choose = (option: ArrangementOption) => {
        setSelected(option);
        setQuery(optionLabel(option));
        setOpen(false);
        setOptions([]);
        setActiveIndex(-1);
    };
    const showResults =
        open &&
        query.trim().length > 0 &&
        (!selected || query !== optionLabel(selected));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Web stranica', href: '/website/aranzmani' },
                {
                    title,
                    href:
                        editing && aranzman
                            ? `/website/aranzmani/${aranzman.id}/uredi`
                            : '/website/aranzmani/dodaj',
                },
            ]}
        >
            <Head title={title} />
            <div className="flex flex-1 flex-col gap-6 rounded-xl p-4">
                <h1 className="text-xl font-semibold">{title}</h1>
                {status && (
                    <p
                        role="status"
                        className="rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-700"
                    >
                        {status}
                    </p>
                )}
                <section className="space-y-3 rounded-xl border border-sidebar-border/70 p-4 md:p-6">
                    <Label htmlFor={`${listId}-input`}>
                        Operativni aranžman
                    </Label>
                    <div
                        className="relative max-w-2xl"
                        onBlur={(event) => {
                            if (
                                !event.currentTarget.contains(
                                    event.relatedTarget,
                                )
                            ) {
                                setOpen(false);
                            }
                        }}
                    >
                        <Input
                            id={`${listId}-input`}
                            role="combobox"
                            aria-autocomplete="list"
                            aria-expanded={showResults}
                            aria-controls={listId}
                            aria-activedescendant={
                                showResults && activeIndex >= 0
                                    ? `${listId}-${activeIndex}`
                                    : undefined
                            }
                            autoComplete="off"
                            placeholder="Počnite unositi naziv postojećeg aranžmana"
                            value={query}
                            onFocus={() => setOpen(true)}
                            onChange={(event) => {
                                setQuery(event.target.value);
                                setOptions([]);
                                setActiveIndex(-1);
                                setOpen(true);
                            }}
                            onKeyDown={(event) => {
                                if (event.key === 'Escape') {
                                    setOpen(false);
                                } else if (
                                    event.key === 'ArrowDown' ||
                                    event.key === 'ArrowUp'
                                ) {
                                    event.preventDefault();
                                    setOpen(true);
                                    setActiveIndex((index) =>
                                        options.length === 0
                                            ? -1
                                            : event.key === 'ArrowDown'
                                              ? Math.min(
                                                    index + 1,
                                                    options.length - 1,
                                                )
                                              : Math.max(index - 1, 0),
                                    );
                                } else if (
                                    event.key === 'Enter' &&
                                    showResults &&
                                    activeIndex >= 0 &&
                                    options[activeIndex]
                                ) {
                                    event.preventDefault();
                                    choose(options[activeIndex]);
                                }
                            }}
                        />
                        {showResults && (
                            <div className="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md">
                                <ul
                                    id={listId}
                                    role="listbox"
                                    aria-label="Postojeći aranžmani"
                                >
                                    {options.map((option, index) => (
                                        <li
                                            role="option"
                                            aria-selected={
                                                activeIndex === index
                                            }
                                            id={`${listId}-${index}`}
                                            key={option.id}
                                        >
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                className={`h-auto w-full justify-start text-left whitespace-normal ${activeIndex === index ? 'bg-accent' : ''}`}
                                                onMouseDown={(event) =>
                                                    event.preventDefault()
                                                }
                                                onClick={() => choose(option)}
                                            >
                                                {optionLabel(option)}
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                                {options.length === 0 && (
                                    <p
                                        role="status"
                                        className="p-3 text-sm text-muted-foreground"
                                    >
                                        {loading
                                            ? 'Pretraga…'
                                            : searchError ||
                                              'Nema dostupnih aranžmana za odabir.'}
                                    </p>
                                )}
                            </div>
                        )}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {selected
                            ? `Odabrano: ${optionLabel(selected)}`
                            : 'Odaberite postojeći operativni aranžman za website informacije.'}
                    </p>
                </section>
                {selected && (
                    <WebsiteContentEditor
                        key={editing ? aranzman?.id : selected.id}
                        arrangement={editing && aranzman ? aranzman : selected}
                        content={websiteContent}
                        categories={websiteCategories}
                        tags={websiteTags}
                        linkedArrangementId={editing ? selected.id : undefined}
                    />
                )}
            </div>
        </AppLayout>
    );
}
