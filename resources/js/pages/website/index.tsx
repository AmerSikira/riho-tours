import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';

type Props = {
    contents: {
        data: {
            id: string;
            title: string;
            slug: string;
            status: string;
            arrangement_id: string;
            arrangement: { sifra: string };
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};
export default function WebsiteIndex({ contents }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Web stranica', href: '/website/aranzmani' },
            ]}
        >
            <Head title="Website aranžmani" />
            <div className="space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold">
                        Website aranžmani
                    </h1>
                    <Button asChild>
                        <Link href="/website/aranzmani/dodaj">
                            Dodajte website sadržaj
                        </Link>
                    </Button>
                </div>
                {contents.data.length === 0 && (
                    <p className="rounded-lg border p-6 text-muted-foreground">
                        Nema website sadržaja. Pronađite postojeći aranžman i
                        dodajte informacije za web stranicu.
                    </p>
                )}
                <div className="divide-y rounded-lg border">
                    {contents.data.map((item) => (
                        <Link
                            key={item.id}
                            href={`/aranzmani/${item.arrangement_id}/uredi#website-informacije`}
                            className="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-muted"
                        >
                            <div>
                                <h2 className="font-medium">{item.title}</h2>
                                <p className="text-sm text-muted-foreground">
                                    {item.arrangement.sifra} · /{item.slug}
                                </p>
                            </div>
                            <span className="rounded-full border px-3 py-1 text-sm">
                                {item.status === 'published'
                                    ? 'Objavljeno'
                                    : 'Draft'}
                            </span>
                        </Link>
                    ))}
                </div>
                <div className="flex gap-3">
                    {contents.prev_page_url && (
                        <Button variant="outline" asChild>
                            <Link href={contents.prev_page_url}>Prethodna</Link>
                        </Button>
                    )}
                    {contents.next_page_url && (
                        <Button variant="outline" asChild>
                            <Link href={contents.next_page_url}>Sljedeća</Link>
                        </Button>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
