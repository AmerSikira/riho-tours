# Platform date formatting

All user-facing full dates use `DD.MM.YYYY` without a trailing dot. Timestamp displays append `HH:mm`; ISO timestamps are displayed in Europe/Sarajevo. Calendar dates must not shift when the browser timezone changes. Database values, requests, API responses, and calculations continue using ISO dates.

`resources/js/lib/dates.ts` supplies date, timestamp, input parsing, and recursive audit-display formatting. The existing `formatDateDisplay` export from `utils.ts` delegates to that module, keeping tables and selectors consistent. Browser PDF invoices and contracts use this formatter for departure and return dates. Server PDFs and spreadsheet exports use PHP's `d.m.Y` format.

`DateInput` provides a text field in the required format and a native calendar button. Its `onValueChange` callback emits ISO dates. Partial or impossible dates block form submission; optional fields can be cleared. Native form submissions use a hidden ISO value when a field name is supplied. Date fields across reservations, arrangements, clients, reports, cash desk, suppliers, and audit filters use this shared component.

Coverage includes leap years, invalid dates, timestamps around midnight, nested audit values, browser PDF wording and travel dates, and actual Chromium typing, calendar changes, clearing, resets, validation, and form transport under an English locale.
