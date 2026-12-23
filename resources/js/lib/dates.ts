/** Format calendar dates consistently without shifting ISO dates between timezones. */
export function formatDateDisplay(value: string | null | undefined): string {
    if (!value) {
        return '-';
    }

    const iso = value.match(/^(\d{4})-(\d{2})-(\d{2})(?:$|[T ])/);

    if (iso) {
        return `${iso[3]}.${iso[2]}.${iso[1]}`;
    }

    const local = value.match(/^(\d{2})\.(\d{2})\.(\d{4})\.?$/);

    return local ? `${local[1]}.${local[2]}.${local[3]}` : value;
}

/** Return null for incomplete or impossible dates; empty dates remain clearable. */
export function parseDateInput(value: string): string | null {
    if (value === '') {
        return '';
    }

    const match = value.match(/^(\d{2})\.(\d{2})\.(\d{4})$/);

    if (!match) {
        return null;
    }

    const [, day, month, year] = match;
    const iso = `${year}-${month}-${day}`;
    const date = new Date(`${iso}T00:00:00Z`);

    return Number(year) > 0 &&
        !Number.isNaN(date.getTime()) &&
        date.toISOString().slice(0, 10) === iso
        ? iso
        : null;
}

/** Use the agency timezone for timestamps while keeping the date portion uniform. */
export function formatDateTimeDisplay(
    value: string | null | undefined,
): string {
    if (!value) {
        return '-';
    }

    if (/^\d{2}\.\d{2}\.\d{4}\.?\s/.test(value)) {
        return value.replace(/^(\d{2}\.\d{2}\.\d{4})\./, '$1');
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value.replace(/^(\d{2}\.\d{2}\.\d{4})\./, '$1');
    }

    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Europe/Sarajevo',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(date);
    const part = (type: string) =>
        parts.find((item) => item.type === type)?.value;

    return `${part('day')}.${part('month')}.${part('year')} ${part('hour')}:${part('minute')}`;
}

/** Format dates inside audit detail displays without mutating the stored audit record. */
export function formatAuditDates(value: unknown): unknown {
    if (Array.isArray(value)) {
        return value.map(formatAuditDates);
    }

    if (value && typeof value === 'object') {
        return Object.fromEntries(
            Object.entries(value).map(([key, item]) => [
                key,
                formatAuditDates(item),
            ]),
        );
    }

    if (
        typeof value === 'string' &&
        /^\d{4}-\d{2}-\d{2}(?:$|[T ])/.test(value)
    ) {
        return value.length > 10
            ? formatDateTimeDisplay(value)
            : formatDateDisplay(value);
    }

    return value;
}
