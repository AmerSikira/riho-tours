import { CalendarDays } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ComponentProps } from 'react';
import { Input } from '@/components/ui/input';
import { formatDateDisplay, parseDateInput } from '@/lib/dates';
import { cn } from '@/lib/utils';

type DateInputProps = Omit<ComponentProps<typeof Input>, 'type' | 'value' | 'defaultValue' | 'onChange' | 'ref'> & {
    value: string;
    onValueChange: (value: string) => void;
};

/** Display DD.MM.YYYY while retaining ISO form values and a native calendar picker. */
export function DateInput({ value, onValueChange, className, min, max, disabled, name, ...props }: DateInputProps) {
    const calendar = useRef<HTMLInputElement>(null);
    const field = useRef<HTMLInputElement>(null);
    const [edit, setEdit] = useState({ source: value, text: value ? formatDateDisplay(value) : '' });
    const text = edit.source === value ? edit.text : value ? formatDateDisplay(value) : '';
    const invalid = text !== '' && parseDateInput(text) === null;

    // Reset native validity after calendar selections and external form resets too.
    useEffect(() => {
        const date = parseDateInput(text);
        const outsideRange = date !== null && date !== '' &&
            ((min != null && date < String(min)) || (max != null && date > String(max)));
        field.current?.setCustomValidity(date === null || outsideRange ? 'Unesite ispravan datum u formatu dd.mm.yyyy.' : '');
    }, [text, min, max]);

    return (
        <div className={cn('relative min-w-0', className)}>
            <Input
                {...props}
                ref={field}
                type="text"
                value={text}
                disabled={disabled}
                placeholder="dd.mm.yyyy"
                maxLength={10}
                pattern="[0-9]{2}\.[0-9]{2}\.[0-9]{4}"
                className="pr-10"
                aria-invalid={invalid || props['aria-invalid'] || undefined}
                onChange={(event) => {
                    const next = parseDateInput(event.target.value);
                    const outsideRange = next !== null && next !== '' &&
                        ((min != null && next < String(min)) || (max != null && next > String(max)));
                    event.target.setCustomValidity(next === null || outsideRange ? 'Unesite ispravan datum u formatu dd.mm.yyyy.' : '');
                    setEdit({ source: next === null || outsideRange ? value : next, text: event.target.value });

                    if (next !== null && !outsideRange) {
onValueChange(next);
}
                }}
            />
            {name && <input type="hidden" name={name} value={value} disabled={disabled} />}
            <input
                ref={calendar}
                type="date"
                value={value}
                min={min}
                max={max}
                disabled={disabled}
                tabIndex={-1}
                aria-hidden="true"
                className="pointer-events-none absolute bottom-0 right-0 h-px w-px opacity-0"
                onChange={(event) => {
                    const next = event.target.value;
                    setEdit({ source: next, text: next ? formatDateDisplay(next) : '' });
                    onValueChange(next);
                }}
            />
            <button
                type="button"
                disabled={disabled}
                aria-label={`${props['aria-label'] ?? 'Datum'}: odaberite u kalendaru`}
                className="absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-md text-muted-foreground focus-visible:outline-2 focus-visible:outline-ring disabled:opacity-50"
                onClick={() => calendar.current?.showPicker()}
            >
                <CalendarDays className="size-4" aria-hidden="true" />
            </button>
        </div>
    );
}
