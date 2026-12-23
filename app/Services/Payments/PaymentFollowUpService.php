<?php

namespace App\Services\Payments;

use App\Models\Reservation;
use Carbon\CarbonImmutable;

class PaymentFollowUpService
{
    /**
     * Share calendar-date calculations between client documents and overdue warnings.
     */
    public function proformaDeadline(Reservation $reservation, string $issueDate): ?CarbonImmutable
    {
        $days = $reservation->arrangement?->proforma_payment_days;

        return $days === null ? null : CarbonImmutable::parse($issueDate, 'Europe/Sarajevo')
            ->startOfDay()->addDays($days);
    }

    /**
     * An unset term or departure date leaves the full-payment deadline undefined.
     */
    public function fullPaymentDeadline(Reservation $reservation): ?CarbonImmutable
    {
        $arrangement = $reservation->arrangement;

        if ($arrangement?->full_payment_days_before_departure === null || $arrangement->datum_polaska === null) {
            return null;
        }

        return CarbonImmutable::parse($arrangement->datum_polaska->toDateString(), 'Europe/Sarajevo')
            ->subDays($arrangement->full_payment_days_before_departure);
    }

    /**
     * Use minor units so rounding cannot leave a fully settled reservation overdue.
     */
    public function totalAmount(Reservation $reservation): int
    {
        $total = 0;

        foreach ($reservation->reservationClients as $passenger) {
            $total += $this->minorUnits($passenger->package?->cijena);
            foreach (['dodatno_na_cijenu', 'boravisna_taksa', 'osiguranje', 'doplata_jednokrevetna_soba', 'doplata_dodatno_sjediste', 'doplata_sjediste_po_zelji'] as $charge) {
                $total += $this->minorUnits($passenger->{$charge});
            }
            $total -= $this->minorUnits($passenger->popust);
        }

        return max($total, 0);
    }

    public function paidAmount(Reservation $reservation): int
    {
        if ($reservation->placanje !== 'na_rate') {
            return 0;
        }

        return array_sum(array_map(
            fn (mixed $row): int => is_array($row) ? $this->minorUnits($row['iznos_uplate'] ?? null) : 0,
            $reservation->rate ?? [],
        ));
    }

    public function isFullyPaid(Reservation $reservation): bool
    {
        return $reservation->placanje === 'placeno'
            || ($reservation->placanje === 'na_rate' && $this->paidAmount($reservation) >= $this->totalAmount($reservation));
    }

    /**
     * Date-only legacy rows no longer prove payment; an actual amount is required.
     */
    public function paidInstallmentCount(Reservation $reservation): int
    {
        return count(array_filter($reservation->rate ?? [], function (mixed $row): bool {
            if (! is_array($row)) {
                return false;
            }

            $paid = $this->minorUnits($row['iznos_uplate'] ?? null);
            $expected = $this->minorUnits($row['iznos_predracuna'] ?? null);

            return $paid > 0 && ($expected === 0 || $paid >= $expected);
        }));
    }

    /**
     * Full payment starts on its deadline; proformas become overdue the next day.
     * Calendar dates follow the agency's local timezone, including around midnight.
     *
     * @return array{tone: ?string, proforma: ?array{deadline: string, outstanding_amount: ?float}, full_payment: ?array{deadline: string, outstanding_amount: float}}
     */
    public function forReservation(Reservation $reservation): array
    {
        $result = ['tone' => null, 'proforma' => null, 'full_payment' => null];
        $arrangement = $reservation->arrangement;

        if ($reservation->status === 'otkazana' || ! $arrangement || $this->isFullyPaid($reservation)) {
            return $result;
        }

        $today = CarbonImmutable::now('Europe/Sarajevo')->startOfDay();

        if ($arrangement->proforma_payment_days !== null && $reservation->placanje === 'na_rate') {
            $earliestDeadline = null;
            $outstanding = 0;
            $hasUnknownAmount = false;

            foreach ($reservation->rate ?? [] as $row) {
                if (! is_array($row) || empty($row['datum_predracuna'])) {
                    continue;
                }

                $deadline = $this->proformaDeadline($reservation, $row['datum_predracuna']);
                $expected = $this->minorUnits($row['iznos_predracuna'] ?? null);
                $paid = $this->minorUnits($row['iznos_uplate'] ?? null);

                if (! $today->greaterThan($deadline) || ($expected > 0 && $paid >= $expected)) {
                    continue;
                }

                $earliestDeadline = $earliestDeadline === null || $deadline->lessThan($earliestDeadline)
                    ? $deadline : $earliestDeadline;
                $hasUnknownAmount = $hasUnknownAmount || $expected === 0;
                $outstanding += max($expected - $paid, 0);
            }

            if ($earliestDeadline !== null) {
                $result['proforma'] = [
                    'deadline' => $earliestDeadline->toDateString(),
                    'outstanding_amount' => $hasUnknownAmount ? null : $outstanding / 100.0,
                ];
                $result['tone'] = 'amber';
            }
        }

        if (($deadline = $this->fullPaymentDeadline($reservation)) !== null) {
            if ($today->greaterThanOrEqualTo($deadline)) {
                $result['full_payment'] = [
                    'deadline' => $deadline->toDateString(),
                    'outstanding_amount' => max($this->totalAmount($reservation) - $this->paidAmount($reservation), 0) / 100.0,
                ];
                $result['tone'] = 'red';
            }
        }

        return $result;
    }

    private function minorUnits(mixed $value): int
    {
        return max((int) round((float) str_replace(',', '.', (string) ($value ?? 0)) * 100), 0);
    }
}
