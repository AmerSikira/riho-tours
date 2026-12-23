import { Head, Link, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';

export type TaxonomyFormProps = {
    title: string;
    baseUrl: string;
    term?: { id: string; name: string };
};

export default function TaxonomyForm({
    title,
    baseUrl,
    term,
}: TaxonomyFormProps) {
    const form = useForm({ name: term?.name ?? '' });
    const pageTitle = term ? 'Uredite naziv' : 'Dodajte naziv';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Web stranica', href: '/website/aranzmani' },
                { title, href: baseUrl },
                {
                    title: pageTitle,
                    href: term
                        ? `${baseUrl}/${term.id}/uredi`
                        : `${baseUrl}/dodaj`,
                },
            ]}
        >
            <Head title={`${pageTitle} – ${title}`} />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{pageTitle}</h1>
                    <Button variant="outline" asChild>
                        <Link href={baseUrl}>Nazad na listu</Link>
                    </Button>
                </div>
                <form
                    className="w-full max-w-2xl space-y-5 rounded-xl border border-sidebar-border/70 p-5"
                    onSubmit={(event) => {
                        event.preventDefault();

                        if (term) {
                            form.patch(`${baseUrl}/${term.id}`);
                        } else {
                            form.post(baseUrl);
                        }
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="taxonomy-name">Naziv</Label>
                        <Input
                            id="taxonomy-name"
                            value={form.data.name}
                            maxLength={100}
                            required
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Sačuvajte
                    </Button>
                </form>
            </div>
        </AppLayout>
    );
}
