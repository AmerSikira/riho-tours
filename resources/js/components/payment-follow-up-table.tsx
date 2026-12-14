import { Link } from '@inertiajs/react';
import { paymentWarningClass } from '@/lib/payment-follow-up';
import { formatDateDisplay } from '@/lib/utils';

export type PaymentFollowUpRow = {
    id: string;
    order_num: number;
    passengers: string;
    arrangement: string;
    deadline: string;
    outstanding_amount: number | null;
};

type Props = {
    title: string;
    tone: 'amber' | 'red';
    rows: PaymentFollowUpRow[];
};

const formatMoney = (amount: number) =>
    `${new Intl.NumberFormat('bs-BA', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(amount)} KM`;

export default function PaymentFollowUpTable({ title, tone, rows }: Props) {
    return (
        <section className="min-w-0 overflow-hidden rounded-xl border border-sidebar-border/70">
            <header
                className={`border-b border-sidebar-border/70 px-4 py-3 ${paymentWarningClass(tone)}`}
            >
                <h2 className="text-base font-semibold">
                    {title} ({rows.length})
                </h2>
            </header>
            <div className="max-h-96 overflow-auto">
                <table className="w-full text-sm">
                    <caption className="sr-only">{title}</caption>
                    <thead className="bg-muted/40 text-left">
                        <tr>
                            <th scope="col" className="px-4 py-3 font-medium">
                                Putnici
                            </th>
                            <th scope="col" className="px-4 py-3 font-medium">
                                Aranžman
                            </th>
                            <th scope="col" className="px-4 py-3 font-medium">
                                Rok uplate
                            </th>
                            <th scope="col" className="px-4 py-3 font-medium">
                                Preostalo
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((row) => (
                            <tr
                                key={row.id}
                                className={`border-t border-sidebar-border/70 ${paymentWarningClass(tone)}`}
                            >
                                <td className="px-4 py-3">
                                    <Link
                                        href={`/rezervacije/${row.id}/uredi`}
                                        className="font-medium underline underline-offset-4"
                                    >
                                        {row.passengers || '-'}
                                        <span className="block text-xs">
                                            Rezervacija #{row.order_num}
                                        </span>
                                    </Link>
                                </td>
                                <td className="px-4 py-3">{row.arrangement}</td>
                                <td className="px-4 py-3 whitespace-nowrap">
                                    {formatDateDisplay(row.deadline)}
                                </td>
                                <td className="px-4 py-3">
                                    {row.outstanding_amount === null
                                        ? 'Iznos nije unesen'
                                        : formatMoney(row.outstanding_amount)}
                                </td>
                            </tr>
                        ))}
                        {rows.length === 0 && (
                            <tr>
                                <td
                                    colSpan={4}
                                    className="px-4 py-6 text-center text-muted-foreground"
                                >
                                    Nema rezervacija za naplatu.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}
