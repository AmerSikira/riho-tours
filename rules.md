1. Everything you write in code must be in English, including identifiers, comments, and inline documentation.
2. Everything user-facing must be in Bosnian, including error and success messages.
3. Every (sensible) piece of code must be commented
4. Try to stick to SOLID principles as much as possible
5. Everything you create you must immediatelly create test for it
6. Everything has soft delete
7. Everything uses UUID as main id key
8. Every table needs to have options: created_by, updated_by, created_at, updated_at
9. Create and edit page for every option: e.g. users, reservations, clients, etc. must be a seperate link and can't be in index. E.g. reservation/create, or reservation/edit/{id}
10. Create file when you can put your progress so you can continue without going all over erything everytime. Call the file progress.md.
11. Everything you need you can find in tasks
12. All user-facing dates across the platform, including forms, filters, tables, charts, invoices, contracts, and exports, must use DD.MM.YYYY without a trailing dot. Timestamp displays may append HH:mm. Keep ISO dates internally for storage, calculations, and API/form transport.
