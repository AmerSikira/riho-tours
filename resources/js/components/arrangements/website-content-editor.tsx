import { Head, Link, router, useForm } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import TiptapEditor from '@/components/ui/tiptap-editor';
import AppLayout from '@/layouts/app-layout';

const slugify = (value: string) =>
    value
        .toLowerCase()
        .replace(/đ/g, 'dj')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');

type Arrangement = {
    id: string | number;
    sifra: string;
    naziv_putovanja: string;
    plan_putovanja?: string | null;
};
type Media = { path: string; type: 'image' | 'video'; url: string };
type Day = { title: string; description: string };
export type WebsiteContent = {
    title: string;
    slug: string;
    short_description: string;
    long_description: string;
    itinerary: Day[];
    excluded_items: string[];
    included_items: string[];
    excursions: string[];
    categories: string[];
    tags: string[];
    status: 'draft' | 'published';
    main_image_url: string | null;
    gallery_media: Media[];
};
type Props = {
    arrangement: Arrangement | null;
    content: WebsiteContent | null;
    categories: string[];
    tags: string[];
    embedded?: boolean;
};
type Form = Omit<WebsiteContent, 'main_image_url' | 'gallery_media'> & {
    main_image_upload: File | null;
    remove_main_image: boolean;
    gallery_uploads: File[];
    kept_gallery: string[];
};

function Taxonomy({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: string[];
    options: string[];
    onChange: (value: string[]) => void;
}) {
    const [name, setName] = useState('');
    const choices = [...new Set([...options, ...value])];
    const add = () => {
        const next = name.trim();

        if (
            next &&
            !value.some(
                (item) => item.toLocaleLowerCase() === next.toLocaleLowerCase(),
            )
        ) {
            onChange([...value, next]);
        }

        setName('');
    };

    return (
        <section className="space-y-3 rounded-lg border p-4">
            <h2 className="font-semibold">{label}</h2>
            <div className="flex flex-wrap gap-3">
                {choices.map((item) => (
                    <label
                        key={item}
                        className="flex items-center gap-2 rounded border px-3 py-2 text-sm"
                    >
                        <input
                            type="checkbox"
                            checked={value.includes(item)}
                            onChange={(event) =>
                                onChange(
                                    event.target.checked
                                        ? [...value, item]
                                        : value.filter(
                                              (entry) => entry !== item,
                                          ),
                                )
                            }
                        />
                        {item}
                    </label>
                ))}
            </div>
            <div className="flex gap-2">
                <Input
                    aria-label={`Nova: ${label}`}
                    value={name}
                    maxLength={100}
                    onChange={(event) => setName(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            add();
                        }
                    }}
                    placeholder="Unesite novi naziv"
                />
                <Button type="button" variant="outline" onClick={add}>
                    Dodajte
                </Button>
            </div>
        </section>
    );
}

export default function WebsiteContentEditor({
    arrangement,
    content,
    categories,
    tags,
    embedded = false,
}: Props) {
    const [search, setSearch] = useState('');
    const [results, setResults] = useState<Arrangement[]>([]);
    const [searchError, setSearchError] = useState('');
    const [searching, setSearching] = useState(false);
    const form = useForm<Form>({
        title: content?.title ?? arrangement?.naziv_putovanja ?? '',
        slug: content?.slug ?? slugify(arrangement?.naziv_putovanja ?? ''),
        short_description: content?.short_description ?? '',
        long_description: content?.long_description ?? '',
        itinerary:
            content?.itinerary ??
            (arrangement?.plan_putovanja
                ? [
                      {
                          title: 'Program putovanja',
                          description: arrangement.plan_putovanja,
                      },
                  ]
                : []),
        excluded_items: content?.excluded_items ?? [],
        included_items: content?.included_items ?? [],
        excursions: content?.excursions ?? [],
        categories: content?.categories ?? [],
        tags: content?.tags ?? [],
        status: content?.status ?? 'draft',
        main_image_upload: null,
        remove_main_image: false,
        gallery_uploads: [],
        kept_gallery: content?.gallery_media.map((item) => item.path) ?? [],
    });
    const { data, setData, errors, processing } = form;
    const [mainPreview, setMainPreview] = useState<string | null>(null);
    useEffect(() => {
        if (!data.main_image_upload) {
            setMainPreview(null);

            return;
        }

        const url = URL.createObjectURL(data.main_image_upload);
        setMainPreview(url);

        return () => URL.revokeObjectURL(url);
    }, [data.main_image_upload]);
    useEffect(() => {
        const controller = new AbortController();

        if (search.trim().length < 2) {
            setResults([]);
            setSearching(false);

            return;
        }

        const timer = window.setTimeout(async () => {
            setSearching(true);
            setSearchError('');

            try {
                const response = await fetch(
                    `/website/aranzmani/pretraga?q=${encodeURIComponent(search)}`,
                    {
                        signal: controller.signal,
                        headers: { Accept: 'application/json' },
                    },
                );

                if (!response.ok) {
                    throw new Error('Search failed');
                }

                setResults(await response.json());
            } catch {
                if (!controller.signal.aborted) {
                    setSearchError('Pretraga nije uspjela. Pokušajte ponovo.');
                }
            } finally {
                if (!controller.signal.aborted) {
                    setSearching(false);
                }
            }
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [search]);
    const moveDay = (index: number, direction: number) => {
        const days = [...data.itinerary];
        [days[index], days[index + direction]] = [
            days[index + direction],
            days[index],
        ];
        setData('itinerary', days);
    };
    const submit = (status: 'draft' | 'published') => {
        if (!arrangement) {
            return;
        }

        form.transform((values) => ({ ...values, status }));
        form.post(`/website/aranzmani/${arrangement.id}`, {
            forceFormData: true,
            preserveScroll: true,
            errorBag: 'website',
            onSuccess: (page) => {
                const saved = (
                    embedded ? page.props.websiteContent : page.props.content
                ) as WebsiteContent;
                const next = {
                    ...data,
                    status: saved.status,
                    main_image_upload: null,
                    remove_main_image: false,
                    gallery_uploads: [],
                    kept_gallery: saved.gallery_media.map((item) => item.path),
                };
                form.setData(next);
                form.setDefaults(next);
            },
        });
    };
    const imageUrl =
        mainPreview ??
        (!data.remove_main_image ? content?.main_image_url : null);

    const Layout = embedded ? InlineLayout : AppLayout;
    const Heading = embedded ? 'h2' : 'h1';

    return (
        <Layout
            breadcrumbs={[
                { title: 'Web stranica', href: '/website/aranzmani' },
                {
                    title: 'Website informacije',
                    href: arrangement
                        ? `/website/aranzmani/${arrangement.id}/uredi`
                        : '/website/aranzmani/dodaj',
                },
            ]}
        >
            {!embedded && <Head title="Website informacije" />}
            <section
                id="website-informacije"
                className={
                    embedded
                        ? 'space-y-6 rounded-xl border border-sidebar-border/70 p-4 md:p-6'
                        : 'mx-auto w-full max-w-5xl space-y-6 p-4 md:p-6'
                }
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <Heading className="text-2xl font-semibold">
                            Website informacije
                        </Heading>
                        <p className="text-sm text-muted-foreground">
                            Javni sadržaj povezan s postojećim aranžmanom.
                        </p>
                    </div>
                    <span className="rounded-full border px-3 py-1 text-sm">
                        {content?.status === 'published'
                            ? 'Objavljeno'
                            : 'Draft'}
                    </span>
                </div>
                {!embedded && (
                    <section className="space-y-3 rounded-lg border p-4">
                        <Label htmlFor="arrangement-search">
                            Pronađite postojeći aranžman
                        </Label>
                        {arrangement && (
                            <p className="font-medium">
                                Povezano: {arrangement.sifra} ·{' '}
                                {arrangement.naziv_putovanja}{' '}
                                <Link
                                    className="ml-2 text-sm underline"
                                    href={`/aranzmani/${arrangement.id}/uredi`}
                                >
                                    Operativni podaci
                                </Link>
                            </p>
                        )}
                        <Input
                            id="arrangement-search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Pretražite po nazivu ili šifri (najmanje 2 znaka)"
                        />
                        <div aria-live="polite">
                            {searching && (
                                <p className="text-sm text-muted-foreground">
                                    Pretraživanje…
                                </p>
                            )}
                            <InputError message={searchError} />
                            {search.trim().length >= 2 &&
                                !searching &&
                                !searchError &&
                                results.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        Nema rezultata.
                                    </p>
                                )}
                        </div>
                        {results.length > 0 && (
                            <ul className="divide-y rounded border">
                                {results.map((item) => (
                                    <li key={item.id}>
                                        <button
                                            type="button"
                                            className="w-full p-3 text-left text-sm hover:bg-muted"
                                            onClick={() => {
                                                if (
                                                    form.isDirty &&
                                                    !window.confirm(
                                                        'Otvoriti drugi aranžman i odbaciti nesačuvane izmjene?',
                                                    )
                                                ) {
                                                    return;
                                                }

                                                router.get(
                                                    `/aranzmani/${item.id}/uredi#website-informacije`,
                                                );
                                            }}
                                        >
                                            {item.sifra} ·{' '}
                                            {item.naziv_putovanja}
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                )}
                {arrangement && (
                    <form
                        className="space-y-6"
                        onSubmit={(event) => {
                            event.preventDefault();
                            submit('draft');
                        }}
                    >
                        {Object.keys(errors).length > 0 && (
                            <div
                                role="alert"
                                className="space-y-1 rounded border border-destructive p-4 text-sm text-destructive"
                            >
                                <p>Provjerite unesene podatke:</p>
                                {Object.entries(errors).map(
                                    ([field, error]) => (
                                        <p key={field}>
                                            {field}: {error}
                                        </p>
                                    ),
                                )}
                            </div>
                        )}
                        {form.recentlySuccessful && (
                            <p
                                role="status"
                                className="rounded border p-3 text-sm"
                            >
                                Website informacije su sačuvane.
                            </p>
                        )}
                        <section className="space-y-5 rounded-lg border p-4 md:p-6">
                            <div className="grid gap-4 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="website-title">
                                        Website naslov
                                    </Label>
                                    <Input
                                        id="website-title"
                                        required
                                        value={data.title}
                                        onChange={(event) =>
                                            setData('title', event.target.value)
                                        }
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="website-slug">
                                        Website slug
                                    </Label>
                                    <Input
                                        id="website-slug"
                                        required
                                        value={data.slug}
                                        onChange={(event) =>
                                            setData('slug', event.target.value)
                                        }
                                        placeholder="npr-mezopotamija"
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        Mala slova, brojevi i crtice. Slug mora
                                        biti jedinstven.
                                    </p>
                                </div>
                            </div>
                            <div className="space-y-2">
                                <h2 className="text-sm font-medium">
                                    Kratki opis
                                </h2>
                                <TiptapEditor
                                    value={data.short_description}
                                    onChange={(value) =>
                                        setData('short_description', value)
                                    }
                                    minHeightClassName="min-h-24"
                                />
                            </div>
                            <div className="space-y-2">
                                <h2 className="text-sm font-medium">
                                    Duži opis
                                </h2>
                                <TiptapEditor
                                    value={data.long_description}
                                    onChange={(value) =>
                                        setData('long_description', value)
                                    }
                                />
                            </div>
                        </section>
                        <section className="space-y-4 rounded-lg border p-4 md:p-6">
                            <div className="flex items-center justify-between gap-2">
                                <h2 className="font-semibold">
                                    Program putovanja
                                </h2>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setData('itinerary', [
                                            ...data.itinerary,
                                            { title: '', description: '' },
                                        ])
                                    }
                                >
                                    Dodajte dan
                                </Button>
                            </div>
                            {data.itinerary.length === 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Program putovanja je prazan.
                                </p>
                            )}
                            {data.itinerary.map((day, index) => (
                                <div
                                    key={index}
                                    className="space-y-3 rounded-lg border bg-muted/20 p-3"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h3 className="mr-auto font-medium">
                                            Dan {index + 1}
                                        </h3>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={index === 0}
                                            onClick={() => moveDay(index, -1)}
                                            aria-label={`Pomjerite dan ${index + 1} gore`}
                                        >
                                            ↑
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={
                                                index ===
                                                data.itinerary.length - 1
                                            }
                                            onClick={() => moveDay(index, 1)}
                                            aria-label={`Pomjerite dan ${index + 1} dolje`}
                                        >
                                            ↓
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                setData(
                                                    'itinerary',
                                                    data.itinerary.filter(
                                                        (_, row) =>
                                                            row !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            Uklonite dan
                                        </Button>
                                    </div>
                                    <Input
                                        aria-label={`Naslov dana ${index + 1}`}
                                        placeholder="Naslov dana"
                                        value={day.title}
                                        onChange={(event) =>
                                            setData(
                                                'itinerary',
                                                data.itinerary.map(
                                                    (item, row) =>
                                                        row === index
                                                            ? {
                                                                  ...item,
                                                                  title: event
                                                                      .target
                                                                      .value,
                                                              }
                                                            : item,
                                                ),
                                            )
                                        }
                                    />
                                    <TiptapEditor
                                        value={day.description}
                                        onChange={(value) =>
                                            setData(
                                                'itinerary',
                                                data.itinerary.map(
                                                    (item, row) =>
                                                        row === index
                                                            ? {
                                                                  ...item,
                                                                  description:
                                                                      value,
                                                              }
                                                            : item,
                                                ),
                                            )
                                        }
                                        minHeightClassName="min-h-32"
                                    />
                                </div>
                            ))}
                        </section>
                        {(
                            [
                                {
                                    field: 'excluded_items',
                                    label: 'Nije uključeno u cijenu',
                                },
                                {
                                    field: 'included_items',
                                    label: 'Uključene stavke',
                                },
                                {
                                    field: 'excursions',
                                    label: 'Fakultativni izleti',
                                },
                            ] as const
                        ).map(({ field, label }) => (
                            <section
                                key={field}
                                className="space-y-4 rounded-lg border p-4 md:p-6"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <h2 className="font-semibold">{label}</h2>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            setData(field, [...data[field], ''])
                                        }
                                    >
                                        Dodajte stavku
                                    </Button>
                                </div>
                                {data[field].length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        Lista je prazna.
                                    </p>
                                )}
                                {data[field].map((item, index) => (
                                    <div
                                        key={index}
                                        className="space-y-2 rounded border p-3"
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="text-sm">
                                                Stavka {index + 1}
                                            </span>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    setData(
                                                        field,
                                                        data[field].filter(
                                                            (_, row) =>
                                                                row !== index,
                                                        ),
                                                    )
                                                }
                                            >
                                                Uklonite
                                            </Button>
                                        </div>
                                        <TiptapEditor
                                            value={item}
                                            onChange={(value) =>
                                                setData(
                                                    field,
                                                    data[field].map(
                                                        (entry, row) =>
                                                            row === index
                                                                ? value
                                                                : entry,
                                                    ),
                                                )
                                            }
                                            minHeightClassName="min-h-20"
                                        />
                                    </div>
                                ))}
                            </section>
                        ))}
                        <section className="space-y-4 rounded-lg border p-4 md:p-6">
                            <h2 className="font-semibold">Glavna slika</h2>
                            {imageUrl && (
                                <img
                                    className="h-48 w-full rounded object-cover"
                                    src={imageUrl}
                                    alt={data.title}
                                />
                            )}
                            <Label htmlFor="website-image">
                                Upload glavne slike (do 10 MB)
                            </Label>
                            <Input
                                id="website-image"
                                type="file"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                onChange={(event) => {
                                    setData(
                                        'main_image_upload',
                                        event.target.files?.[0] ?? null,
                                    );
                                    setData('remove_main_image', false);
                                }}
                            />
                            {content?.main_image_url && (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={data.remove_main_image}
                                        onChange={(event) =>
                                            setData(
                                                'remove_main_image',
                                                event.target.checked,
                                            )
                                        }
                                    />
                                    Uklonite postojeću glavnu sliku
                                </label>
                            )}
                        </section>
                        <section className="space-y-4 rounded-lg border p-4 md:p-6">
                            <h2 className="font-semibold">Galerija</h2>
                            <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                                {content?.gallery_media.map((item) => (
                                    <div
                                        key={item.path}
                                        className="space-y-2 rounded border p-2"
                                    >
                                        {item.type === 'video' ? (
                                            <video
                                                className="h-36 w-full rounded object-cover"
                                                src={item.url}
                                                controls
                                            />
                                        ) : (
                                            <img
                                                className="h-36 w-full rounded object-cover"
                                                src={item.url}
                                                alt="Slika iz galerije"
                                            />
                                        )}
                                        <label className="flex items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                checked={data.kept_gallery.includes(
                                                    item.path,
                                                )}
                                                onChange={(event) =>
                                                    setData(
                                                        'kept_gallery',
                                                        event.target.checked
                                                            ? [
                                                                  ...data.kept_gallery,
                                                                  item.path,
                                                              ]
                                                            : data.kept_gallery.filter(
                                                                  (path) =>
                                                                      path !==
                                                                      item.path,
                                                              ),
                                                    )
                                                }
                                            />
                                            Zadržite
                                        </label>
                                    </div>
                                ))}
                            </div>
                            <Label htmlFor="website-gallery">
                                Dodajte slike ili video (do 20 MB po datoteci)
                            </Label>
                            <Input
                                id="website-gallery"
                                type="file"
                                multiple
                                accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm"
                                onChange={(event) =>
                                    setData('gallery_uploads', [
                                        ...data.gallery_uploads,
                                        ...Array.from(event.target.files ?? []),
                                    ])
                                }
                            />
                            {data.gallery_uploads.map((file, index) => (
                                <div
                                    key={`${file.name}-${index}`}
                                    className="flex items-center justify-between gap-2 text-sm"
                                >
                                    <span className="truncate">
                                        {file.name}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            setData(
                                                'gallery_uploads',
                                                data.gallery_uploads.filter(
                                                    (_, row) => row !== index,
                                                ),
                                            )
                                        }
                                    >
                                        Uklonite
                                    </Button>
                                </div>
                            ))}
                        </section>
                        <div className="grid gap-4 md:grid-cols-2">
                            <Taxonomy
                                label="Website kategorije"
                                value={data.categories}
                                options={categories}
                                onChange={(value) =>
                                    setData('categories', value)
                                }
                            />
                            <Taxonomy
                                label="Website oznake"
                                value={data.tags}
                                options={tags}
                                onChange={(value) => setData('tags', value)}
                            />
                        </div>
                        {form.progress && (
                            <p role="status">
                                Upload: {form.progress.percentage}%
                            </p>
                        )}
                        <div className="flex flex-wrap gap-3">
                            <Button
                                disabled={processing}
                                type="submit"
                                variant="outline"
                            >
                                Sačuvajte draft
                            </Button>
                            <Button
                                disabled={processing}
                                type="button"
                                onClick={() => submit('published')}
                            >
                                Sačuvajte ready
                            </Button>
                            {!embedded && (
                                <Button asChild variant="ghost">
                                    <Link href="/website/aranzmani">
                                        Nazad na listu
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </form>
                )}
            </section>
        </Layout>
    );
}

function InlineLayout({
    children,
}: {
    children: ReactNode;
    breadcrumbs?: unknown;
}) {
    return <Fragment>{children}</Fragment>;
}
