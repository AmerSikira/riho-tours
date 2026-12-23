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

Both browser-generated previews and server-generated financial PDFs display the configured proforma and full-payment deadlines in `DD.MM.YYYY` format. Installment proformas use their displayed issue date. Reservation create/edit options include the arrangement terms so unsaved previews use the current form data. Paid invoices and advance invoices do not display these deadlines.

Proforma deadline labels are `Rok uplate tekućeg predračuna:` and `Kompletno plaćanje mora biti završeno do:` in both PDF implementations. Departure and return dates use the same date format as the issue date and deadlines.

An old proforma issue date alone does not enable warnings: the arrangement must have a configured payment term. Empty terms deliberately disable follow-up. Local data inspection on December 23, 2026 found no arrangements with either term configured. The user reports a three-day term in their application, so this local observation does not establish the cause of their reported failure. No business settings were changed during diagnosis.

Follow-up always uses the saved installment's `datum_predracuna` plus the arrangement's term, never the reservation's `created_at`. A regression saves a three-day arrangement term and a ten-day-old installment date through the edit endpoints, checks the dashboard warning, reservation color, and PDF deadline, and proves changing only the proforma date clears the warning. It runs with both newly created and months-old reservations.

Arrangement save diagnosis reproduced a validation failure that also prevents payment terms from being saved: the edit form includes `commission_percent` for ordinary packages, initialized from accommodation costs, and the previous maximum of 100 rejected those costs. Subagent profit percentages above 100 were also rejected both by browser inputs and server validation. That upper limit has been removed in arrangement and package create/edit flows; negative percentages remain invalid. Arrangement edits submit multipart data as POST with `_method=PATCH` so PHP parses fields and image uploads before Laravel dispatches the update. Regression coverage checks payment-term creation, editing, reload, and clearing alongside package values above 100 and image uploads.

Validation: `php artisan test --compact tests/Feature/Payments/PaymentFollowUpTest.php tests/Feature/Rezervacije/RezervacijeManagementTest.php tests/Feature/Blagajna/PaymentLedgerTest.php`.
