# Reservation payment follow-up

Arrangements have two independent, optional payment terms. Both offer 1, 2, 3, 4, 5, 6, 7, 10, 14, 21, 25, and 30 calendar days. Empty terms disable their respective warnings for both new and existing arrangements. Changing a term immediately applies to existing reservations.

- Proforma payment term: issue date plus the selected number of days. An unsettled proforma becomes overdue the following day.
- Full payment term: departure date minus the selected number of days. An unsettled reservation requires attention on the deadline date itself.

Deadlines use calendar dates in Europe/Sarajevo. Cancelled and fully paid reservations do not require follow-up. Departure does not clear an unpaid obligation.

Actual installment payment amounts must cover the reservation total to establish full payment; payment dates alone are insufficient. The total includes passenger package prices, additional charges, and discounts. An explicit `Plaćeno` selection establishes full payment and clears all warnings, including stale installment warnings.

A proforma is settled when its installment payment amount covers its proforma amount. Partial payments remain outstanding. Dated proformas without amounts remain overdue until an amount is entered and covered; their outstanding amounts are displayed as unknown rather than zero.

Reservation row priority is red for an unmet full-payment deadline, then amber for an overdue proforma, then the existing dimming for travel that has started. Text labels identify the payment warning independently of color. Tailwind color classes are shared in `resources/js/lib/payment-follow-up.ts`.

The dashboard has separate proforma and full-payment tables, with one row per reservation in each. Reservations can appear in both. Rows show all passenger names, arrangement, deadline, outstanding amount, and a reservation edit link. Proforma rows combine overdue amounts and use the earliest overdue deadline. Missing amounts make the combined amount unknown. Tables are ordered by deadline and retain all matching reservations in scrollable lists.

The shared `PaymentFollowUpService` supplies dashboard and reservation list calculations. The existing reservation payment badge also requires actual amounts and cannot report all installments paid while a balance remains.

Validation: `php artisan test --compact tests/Feature/Payments/PaymentFollowUpTest.php tests/Feature/Rezervacije/RezervacijeManagementTest.php tests/Feature/Blagajna/PaymentLedgerTest.php`.
