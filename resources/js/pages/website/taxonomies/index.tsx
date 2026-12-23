import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';

type Props = {
    title: string;
    baseUrl: string;
    terms: { id: string; name: string }[];
    canManage: boolean;
    status?: string;
};

export default function TaxonomyIndex({
    title,
    baseUrl,
    terms,
    canManage,
    status,
}: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Web stranica', href: '/website/aranzmani' },
                { title, href: baseUrl },
            ]}
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{title}</h1>
                    {canManage && (
                        <Button asChild>
                            <Link href={`${baseUrl}/dodaj`}>
                                <Plus className="mr-2 size-4" />
                                Dodajte
                            </Link>
                        </Button>
                    )}
                </div>
                {status && (
                    <p role="status" className="rounded-md border p-3 text-sm">
                        {status}
                    </p>
                )}
                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/40 text-left">
                            <tr>
                                <th className="px-4 py-3 font-medium">Naziv</th>
                                {canManage && (
                                    <th className="px-4 py-3 text-right font-medium">
                                        Akcije
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {terms.map((term) => (
                                <tr
                                    key={term.id}
                                    className="border-t border-sidebar-border/70"
                                >
                                    <td className="px-4 py-3">{term.name}</td>
                                    {canManage && (
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={`${baseUrl}/${term.id}/uredi`}
                                                    >
                                                        Uredite
                                                    </Link>
                                                </Button>
                                                <Button
                                                    variant="destructive"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.delete(
                                                            `${baseUrl}/${term.id}`,
                                                        )
                                                    }
                                                >
                                                    Obrišite
                                                </Button>
                                            </div>
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {terms.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={canManage ? 2 : 1}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Lista je prazna.
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
