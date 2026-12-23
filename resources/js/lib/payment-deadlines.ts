export type PaymentTerms = {
    datum_polaska: string | null;
    proforma_payment_days?: number | null;
    full_payment_days_before_departure?: number | null;
};

/** Keep date-only arithmetic independent of browser timezone and daylight saving. */
function shiftDate(date: string, days: number): string {
    const value = new Date(`${date.slice(0, 10)}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return [value.getUTCDate(), value.getUTCMonth() + 1, value.getUTCFullYear()]
        .map((part, index) => String(part).padStart(index === 2 ? 4 : 2, '0'))
        .join('.');
}

/** Match the server's agency date when creating a document around midnight. */
export function agencyDate(now = new Date()): string {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Europe/Sarajevo', year: 'numeric', month: '2-digit', day: '2-digit',
    }).formatToParts(now);
    const part = (type: string) => parts.find((value) => value.type === type)?.value;

    return `${part('year')}-${part('month')}-${part('day')}`;
}

/** The issue date is already formatted for the document as DD.MM.YYYY. */
export function paymentDeadlines(issueDate: string, terms: PaymentTerms) {
    const [day, month, year] = issueDate.split('.');

    return {
        dueDate: terms.proforma_payment_days == null ? null
            : shiftDate(`${year}-${month}-${day}`, terms.proforma_payment_days),
        fullPaymentDueDate: terms.full_payment_days_before_departure == null || !terms.datum_polaska ? null
            : shiftDate(terms.datum_polaska, -terms.full_payment_days_before_departure),
    };
}
