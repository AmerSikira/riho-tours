export type PaymentFollowUp = {
    tone: 'amber' | 'red' | null;
    proforma: { deadline: string; outstanding_amount: number | null } | null;
    full_payment: { deadline: string; outstanding_amount: number } | null;
};

export function paymentWarningClass(tone: PaymentFollowUp['tone']): string {
    if (tone === 'red') {
        return 'bg-red-100 text-red-950 dark:bg-red-950/50 dark:text-red-100';
    }

    if (tone === 'amber') {
        return 'bg-amber-100 text-amber-950 dark:bg-amber-950/50 dark:text-amber-100';
    }

    return '';
}

export function paymentWarningLabel(tone: PaymentFollowUp['tone']): string {
    if (tone === 'red') {
        return 'Rok pune uplate';
    }

    if (tone === 'amber') {
        return 'Predračun u kašnjenju';
    }

    return '';
}
