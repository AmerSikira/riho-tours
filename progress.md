# Progress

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
