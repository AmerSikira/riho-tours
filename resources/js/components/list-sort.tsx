import { router, usePage } from '@inertiajs/react';
import { useId } from 'react';

type Props = {
    columns: Record<string, string>;
};

/** Sort the full result set and keep existing URL filters when changing order. */
export default function ListSort({ columns }: Props) {
    const id = useId();
    const { url, props } = usePage();
    const filters = props.filters as {
        sort_by?: string;
        sort_direction?: string;
    };
    const column = filters.sort_by || 'created_at';
    const direction = filters.sort_by
        ? (filters.sort_direction ?? 'desc')
        : 'desc';

    return (
        <div className="flex flex-wrap items-center justify-end gap-2">
            <label htmlFor={id} className="text-sm font-medium">
                Sortiranje
            </label>
            <select
                id={id}
                className="h-9 max-w-full rounded-md border border-input bg-background px-3 text-sm"
                value={`${column}:${direction}`}
                onChange={(event) => {
                    const [sortBy, sortDirection] =
                        event.target.value.split(':');
                    const [path, query = ''] = url.split('?');
                    const parameters = new URLSearchParams(query);
                    parameters.delete('page');
                    parameters.set('sort_by', sortBy);
                    parameters.set('sort_direction', sortDirection);
                    router.get(
                        `${path}?${parameters.toString()}`,
                        {},
                        { preserveScroll: true, replace: true },
                    );
                }}
            >
                <option value="created_at:desc">Najnovije prvo</option>
                <option value="created_at:asc">Najstarije prvo</option>
                {Object.entries(columns).flatMap(([value, label]) => [
                    <option key={`${value}:asc`} value={`${value}:asc`}>
                        {label} — rastuće
                    </option>,
                    <option key={`${value}:desc`} value={`${value}:desc`}>
                        {label} — opadajuće
                    </option>,
                ])}
            </select>
        </div>
    );
}
