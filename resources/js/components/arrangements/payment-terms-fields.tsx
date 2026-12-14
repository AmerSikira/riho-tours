import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

type Props = {
    options: number[];
    proformaDays: string;
    fullPaymentDays: string;
    onProformaChange: (value: string) => void;
    onFullPaymentChange: (value: string) => void;
    proformaError?: string;
    fullPaymentError?: string;
};

export default function PaymentTermsFields({
    options,
    proformaDays,
    fullPaymentDays,
    onProformaChange,
    onFullPaymentChange,
    proformaError,
    fullPaymentError,
}: Props) {
    return (
        <fieldset className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
            <legend className="px-1 text-sm font-semibold">
                Rokovi plaćanja
            </legend>
            <div className="grid gap-2">
                <Label htmlFor="proforma_payment_days">
                    Rok uplate od datuma predračuna
                </Label>
                <select
                    id="proforma_payment_days"
                    value={proformaDays}
                    onChange={(event) => onProformaChange(event.target.value)}
                    className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">Bez roka</option>
                    {options.map((days) => (
                        <option key={days} value={days}>
                            {days} {days === 1 ? 'dan' : 'dana'}
                        </option>
                    ))}
                </select>
                <p className="text-xs text-muted-foreground">
                    Neplaćeni predračuni označavaju se žuto nakon isteka roka.
                </p>
                <InputError message={proformaError} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="full_payment_days_before_departure">
                    Puna uplata prije polaska
                </Label>
                <select
                    id="full_payment_days_before_departure"
                    value={fullPaymentDays}
                    onChange={(event) =>
                        onFullPaymentChange(event.target.value)
                    }
                    className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                    <option value="">Bez roka</option>
                    {options.map((days) => (
                        <option key={days} value={days}>
                            {days} {days === 1 ? 'dan' : 'dana'}
                        </option>
                    ))}
                </select>
                <p className="text-xs text-muted-foreground">
                    Nepodmirene rezervacije označavaju se crveno na dan roka.
                </p>
                <InputError message={fullPaymentError} />
            </div>
        </fieldset>
    );
}
