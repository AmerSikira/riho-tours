# Progress

## 2026-12-22 — Payment deadlines on proformas
- Traced arrangement payment terms, installment issue dates, dashboard overdue warnings, and the shared financial PDF generation path before implementation.
- Added Bosnian `Rok uplate` and `Rok pune uplate` next to proforma document metadata, using `DD.MM.YYYY` and existing arrangement terms. Covers standard and installment proformas, internal previews, signed public links, and downloads.
- Shared deadline calculations with `PaymentFollowUpService` so PDFs and overdue warnings use the same calendar-date rules. Document issue dates now use the agency's Europe/Sarajevo timezone.
- Preserved optional `Bez roka` settings and existing issue-date behavior: standard proformas use the rendering date; installments use their saved proforma date with existing payment-date/today fallbacks. No new issue-date persistence or default payment terms were introduced.
- Added regression coverage for document types, internal/public access, downloads, separately optional terms, timezone boundaries, and legacy installment dates. Validation: 26 payment tests (159 assertions), 27 contract-sharing tests (17,382 assertions), PHP formatting, and whitespace checks passed. Changes remain local and undeployed.

## 2026-12-14
- Expanded contract reliability verification with deterministic fault injection, 1,000 sequential sends/2,000 guest reads, 1,000 seeded lifecycle operations, real primary/fallback rendering, real Chromium popup tests, and 32-process stress testing. See `docs/testing/contract-sharing.md` for commands, results, and scope.
- Reproduced and fixed cleanup/renewal races, partial-file publication, loss of existing copies after database failures, exact-expiration inconsistency, and loss of a loaded PDF after a failed refresh read. Serialized local copy mutations with OS locks and kept rendering outside short publication transactions.
- Added frontend, browser, and concurrent stress checks to `.github/workflows/tests.yml`.
- Final targeted validation: 28 PHP tests (17,385 assertions), four frontend unit tests, four Chromium tests, and 48,000 concurrent HTTP requests passed; the sequential test adds another 3,000 HTTP requests. Changes remain local and undeployed.
- Investigated intermittent contract sharing and reproduced a public-link 404 when a render-revision refresh fails despite an authorized, unexpired PDF already being stored.
- Kept the existing PDF available during render-revision refresh failures and retained signature, expiration, and missing-copy checks.
- Reserved WhatsApp and public PDF tabs synchronously during the user's click, before asynchronous share preparation; blocked popups now show a Bosnian error instead of silently doing nothing.
- Added backend regressions for failed refreshes and rejected access, plus frontend tests for delayed preparation, popup blocking, preparation failures, and closed tabs (`npm run test:frontend`, Node 22.6+).
- Initial validation before stress expansion: 11 contract tests and 4 frontend tests passed. Production build, PHP formatting, and targeted ESLint checks passed. Full PHP suite has 40 failures in unrelated permission/settings tests (81 passed, 2 skipped); TypeScript checking reports an unrelated `forceFormData` error in `resources/js/pages/settings/profile.tsx:117`. Changes are local and have not been deployed.

## 2026-03-13
- Pročitana pravila iz `rules.md`.
- Nije pronađen `tasks.md`; kreiran je novi backlog prema `scope.md`.
- Završena arhitektura sistema (Task 1) u `docs/01-system-architecture.md`.
- Završena analiza zahtjeva i razrada modula (Task 2) u `docs/02-requirements-analysis-and-modules.md`.
- Završen dizajn baze podataka (Task 3) u `docs/03-database-design.md`.
- Instaliran `spatie/laravel-permission` paket, migrirane permission tabele i kreirane osnovne role: `admin`, `agent`.
- Dodan seeder za default korisnike: `user1@user.com` (admin) i `user2@user.com` (agent), sa lozinkom `Amer123#!`.
- Implementiran modul `Upravljanje korisnicima`: sidebar stavka, ruta `/korisnici` sa pretragom po imenu, ruta `/korisnici/dodaj` sa formom za kreiranje korisnika i dodjelu uloge.
- Dodan status korisnika (`Aktivan` / `Neaktivan`) i login blokada za neaktivne korisnike.
- U tabelu korisnika dodane akcije preko menija na tri tačke: `Urediti`, `Aktivirati/Deaktivirati`, divider, `Obrisati`.
- Dodan modul `Dozvole`: sidebar stavka, tabela dozvola, dodavanje nove dozvole i uređivanje dozvole sa checkboxovima za role.
- Dodan seed početnih dozvola i mapiranje pristupa (`admin` sve, `agent` samo `uređivanje ličnog profila`), uz zaštitu da se rola ne može obrisati dok ima dodijeljene korisnike.
- Uveden globalni confirm prompt prije svakog `DELETE` zahtjeva u aplikaciji (i za `router.delete` i za delete forme).
- Koncept promijenjen sa `Dozvole` na `Uloge`: sada se role kreiraju/uređuju i njima se dodjeljuju dozvole putem checkboxova.
- Implementiran modul `Aranžmani` (lista, pretraga, kreiranje, uređivanje i soft delete) sa poljima prema opisu iz `scope.md/tasks.md`.
- Svaki aranžman sada podržava više paketa u odvojenoj tabeli `aranzman_paketi` sa zasebnim CRUD ekranima po aranžmanu.
- Sljedeći korak: RBAC sistem (Task 4).
- Migracija glavnih entiteta na UUID ključeve: `users`, `aranzmani`, `aranzman_paketi`, `aranzman_slike`, `rezervacije`, `klijenti`, `rezervacija_klijenti`, `settings`, uz `HasUuids` na modelima i UUID foreign ključeve u migracijama.
- Spatie pivoti za korisničke role/dozvole ažurirani da koriste UUID morph ključ (`model_uuid`) kompatibilan sa UUID `users.id`.
- Uveden soft delete kao standard za preostale delete-flow entitete: `users`, `roles`, `permissions`, `settings`, `rezervacija_klijenti`; dodani `SoftDeletes` traitovi, migracija za `deleted_at`, i ažurirana logika sync-a klijenata u rezervacijama da radi bez hard delete.
- Dodan audit trail sistem prema industrijskoj praksi: nova tabela `audit_logs`, servis i trait za automatsko logovanje `created/updated/deleted/restored` događaja (ko, šta, kada + diff starih/novih vrijednosti + request context).
- Dodana nova sekcija `Izmjene` (`/izmjene`) u sidebaru sa pretragom po korisniku/lokaciji/datumu i expandable redovima za potpune detalje audit zapisa.
- Dodani snapshot seederi za kompletan domen (`aranžmani`, `paketi`, `klijenti`, `rezervacije`, `rezervacija_klijenti`) i posebni snapshot seeder za `company settings` sa vrijednostima kopiranim iz trenutne baze.
- Dodana paginacija na `Izmjene` stranici (backend `paginate` + frontend navigacija `Prethodna/Sljedeća`) uz zadržavanje aktivnih filtera.
- Seederi prošireni na veliki dataset: višestruki aranžmani, više paketa po aranžmanu, 60+ klijenata i 40+ rezervacija sa stavkama, uz zadržan originalni snapshot unos (`hehe`) i postojeće company settings podatke.
- Redizajniran korisnički profil ekran na ruti `/korisnici/{id}` u social-style formatu (hero header, profil kartice, sekcioniran edit), uz zadržanu kompatibilnost stare rute `/korisnici/{id}/uredi`.

## 2026-12-14 — List sorting and standalone website removal
- Added shared server-side sorting and Bosnian sorting controls for arrangements, reservations, users, clients, suppliers, roles, global packages, arrangement packages, and web reservations. Lists default to creation date descending; supported fields can be sorted in either direction. Search and pagination preserve ordering, with deterministic tie breakers.
- Grouped package lists sort by the most recent creation date in each group. Existing reservation column sorting remains available.
- Removed the Web stranica sidebar entry, standalone website pages, and all /website/aranzmani routes. Website content remains editable inside arrangements, saving through the permission-protected /aranzmani/{aranzman}/website-informacije endpoint. Removed unused standalone editor search and navigation.
- Added sorting regressions covering defaults, directions, unsupported input, filtered pagination, grouped packages, and nested packages. Updated website route regressions and repaired outdated permission/cost fixtures in affected tests.
- Validation: 65 targeted feature tests passed (1131 assertions); production build, TypeScript checking, targeted ESLint, PHP formatting, and git diff whitespace checks passed. Changes are local and have not been deployed.

- Follow-up: moved sorting controls to the right directly above each table, with a compact gap; reservation selection actions and notices now appear above the sorting/table group. TypeScript and targeted ESLint checks passed.

## 2026-12-23 — Proforma payment deadline diagnosis
- Reviewed existing uncommitted server PDF deadline changes and completed the separate browser PDF preview path for reservation creation and editing, including installment proformas. Both paths display configured deadlines in DD.MM.YYYY format.
- Added arrangement payment terms to form options and calendar-date helpers that use Europe/Sarajevo for today's issue date and timezone-independent deadline arithmetic.
- Confirmed local arrangements have no payment terms configured, intentionally disabling overdue warnings. Existing business data was not changed. Added a regression proving that enabling terms immediately includes existing past-dated installments in dashboard lists and marks the reservation red when full payment is due.
- Validation: 39 targeted PHP tests passed (383 assertions), 8 frontend tests passed, and TypeScript checking passed. Changes remain local.
- Follow-up clarification: the reported reservation exists locally with an unpaid 250 KM installment dated December 9. Its linked arrangement has null terms in this database; applying a three-day term in memory produces an amber warning with a December 12 deadline. The discrepancy with the user's saved three-day setting remains unresolved. The calculation already uses the installment proforma date, not reservation creation time. Added endpoint-to-document regression coverage for a three-day term and a ten-day-old invoice on both new and old reservations, including recalculation after changing only the invoice date.
- Arrangement save follow-up: reproduced rejected saves when the form submits commission_percent above 100, including the hidden field initialized from accommodation costs on ordinary arrangements. Removed the upper bound from all four request validators and all four create/edit inputs. Negative profit remains invalid. Changed arrangement editing to POST with a PATCH method override for PHP multipart parsing. Added regressions for payment terms being saved, reloaded, changed, and cleared with package values above 100 and image uploads, plus standalone subagent package creation/editing and negative-value rejection.
- Validation for the arrangement fixes: 45 feature tests passed (515 assertions); TypeScript, targeted ESLint, and targeted PHP formatting checks passed.

## 2026-12-23 — Platform date format and proforma labels
- Updated both PDF implementations to use the requested proforma deadline labels. Browser-generated invoices and contracts now format departure and return dates as DD.MM.YYYY.
- Centralized date display without a trailing dot, standardized API-use timestamps and audit displays, and formatted web-reservation trend tooltips. Replaced every visible native date field with a shared DD.MM.YYYY text input and calendar picker, preserving ISO form values and validating impossible calendar dates.
- Updated the project date-format rule to cover all user-facing surfaces. Added documentation in docs/date-formatting.md.
- Validation: 46 targeted feature tests passed (578 assertions), 12 frontend tests passed, and 2 Chromium regressions passed. TypeScript, targeted ESLint, PHP formatting, production build, and whitespace checks passed. Changes remain local and have not been deployed.
- Integration validation: the complete PHP suite reported 170 passed, 2 skipped, and 12 failed tests (19234 assertions). All 12 failures were reproduced on the unchanged main commit 8d123d8 in an isolated worktree: legacy home-route expectations, audit/settings access fixtures, and snapshot company-name expectations. These are pre-existing failures; the targeted change regressions remain green.


## 2026-12-28 — Document sharing follows the current origin
- Removed APP_URL overrides from financial-document and contract share URL construction. Links now use the active request's scheme, host, and port, covering production domains, alternate domains, and localhost.
- Added endpoint regressions for all four financial-document types and contract sharing with intentionally mismatched APP_URL settings. All three origin cases failed before the fix and passed afterward (78 assertions).
- Changes remain local and have not been deployed.
- Validation: all 31 contract feature tests passed (17,463 assertions); targeted PHP formatting and whitespace checks passed.
