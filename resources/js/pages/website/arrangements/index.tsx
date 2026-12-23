import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import PaginationControls from '@/components/pagination-controls';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';

type Props = {
    arrangements: {
        data: Array<{
            id: string;
            title: string;
            slug: string;
            status: string;
            arrangement: { id: string; sifra: string; naziv_putovanja: string };
        }>;
        current_page: number;
        last_page: number;
        total: number;
    };
    filters: { search?: string };
};

export default function WebsiteArrangementsIndex({
    arrangements,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const { auth } = usePage().props as {
        auth?: { user?: { permissions?: string[] } };
    };
    const canEdit = auth?.user?.permissions?.includes('uređivanje aranžmana');
    const visit = (page = 1) =>
        router.get(
            '/website/aranzmani',
            { search, page },
            { preserveState: true, replace: true },
        );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Web stranica', href: '/website/aranzmani' },
                { title: 'Svi aranžmani', href: '/website/aranzmani' },
            ]}
        >
            <Head title="Website aranžmani" />
            <div className="flex flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">
                        Svi website aranžmani
                    </h1>
                    {canEdit && (
                        <Button asChild>
                            <Link href="/website/aranzmani/dodaj">
                                Dodaj aranžman
                            </Link>
                        </Button>
                    )}
                </div>
                <form
                    className="flex max-w-lg gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        visit();
                    }}
                >
                    <Input
                        aria-label="Pretraga website aranžmana"
                        placeholder="Pretraga po naslovu, nazivu ili šifri"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <Button type="submit" variant="secondary">
                        Pretražite
                    </Button>
                </form>
                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/40">
                            <tr>
                                <th className="p-3">Website naslov</th>
                                <th className="p-3">Operativni aranžman</th>
                                <th className="p-3">Status</th>
                                <th className="p-3">
                                    <span className="sr-only">Akcije</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {arrangements.data.map((content) => (
                                <tr
                                    className="border-b last:border-0"
                                    key={content.id}
                                >
                                    <td className="p-3">
                                        <div className="font-medium">
                                            {content.title}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {content.slug}
                                        </div>
                                    </td>
                                    <td className="p-3">
                                        {content.arrangement.sifra} —{' '}
                                        {content.arrangement.naziv_putovanja}
                                    </td>
                                    <td className="p-3">
                                        <Badge variant="secondary">
                                            {content.status === 'published'
                                                ? 'Objavljeno'
                                                : 'Draft'}
                                        </Badge>
                                    </td>
                                    <td className="p-3 text-right">
                                        {canEdit && (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <Link
                                                    href={`/website/aranzmani/${content.arrangement.id}/uredi`}
                                                >
                                                    Uredite
                                                </Link>
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {arrangements.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="p-6 text-center text-muted-foreground"
                                    >
                                        Nema website aranžmana.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                <PaginationControls
                    currentPage={arrangements.current_page}
                    lastPage={arrangements.last_page}
                    total={arrangements.total}
                    onPageChange={visit}
                    entityLabel="aranžmana"
                />
            </div>
        </AppLayout>
    );
}
