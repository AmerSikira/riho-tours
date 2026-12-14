# Contract sharing reliability checks

Verified locally on 14 December 2026. All testing uses disposable reservations and private storage; no messages are sent to recipients.

Final targeted results: 28 PHP tests (17,385 assertions), four frontend unit tests, four Chromium tests, and the 48,000-request concurrent run passed. Together with the sequential test, this exercises 51,000 share/open/download requests.

## Repeatable commands

```sh
php artisan test --compact tests/Feature/Contracts
npm run test:frontend
npm run test:browser
php tests/Stress/contract-sharing.php 32 500
```

The frontend unit runner requires Node 22.6 or newer. Browser tests use the project's Puppeteer installation and Chromium. The stress runner creates its own SQLite database and storage directory under the system temporary directory, checks isolation before migrations, and removes the fixture afterward. Worker counts are capped at 32; iterations per worker are capped at 1,000.

## Coverage and results

| Check | Workload | Result |
| --- | --- | --- |
| Sequential HTTP requests | 1,000 authenticated share POSTs and 2,000 guest PDF opens/downloads across ten reservations | Passed |
| Concurrent HTTP requests | 32 independent PHP workers; 16,000 authenticated share POSTs and 32,000 guest PDF opens/downloads across four reservations | Passed |
| Mixed lifecycle operations | 1,000 seeded operations across five reservations: sharing, invalidation, advancing time, cleanup, and availability checks | Passed |
| Real PDF rendering | Three first-attempt documents through normal rendering and three with the primary renderer forced to fail, exercising actual DOMPDF fallback | Passed |
| Browser popup behavior | Actual Chromium with popup blocking enabled; immediate and 6.5-second preparation delays, desktop and mobile viewports | Passed |
| Worker crash recovery | Worker exits during rendering while holding the reservation lock; existing copy survives and subsequent workers complete | Passed |
| Storage faults | Interrupted/short PDF writes, failed/short metadata writes, PDF and metadata rename failures | Passed |
| Database faults | Save failure while renewing a stale but valid copy | Passed |
| Access boundaries | Exact expiration, invalidation, missing files, malformed/foreign signatures, failed refresh reads | Passed |

The concurrency runner uses deterministic PDF-sized bytes and a delayed renderer to isolate copy publication, reuse, locking, authentication, and public HTTP responses. It checks every response body, verifies only one successful render per reservation, and rejects leftover temporary files. Real renderer coverage is separate in the feature suite.

## Fixes enforced by these tests

- Copy mutations for one reservation share an OS file lock on the same local filesystem as the PDF. Worker exit releases the lock automatically.
- Cleanup reloads each reservation after acquiring its lock so it cannot delete a copy renewed after the initial scan.
- PDF and metadata writes are staged and checked for short writes. Complete files replace the current copy through local filesystem renames.
- Database changes and publication use a short transaction after rendering. A failed database save cannot overwrite a working copy, and rendering does not hold a SQLite write transaction open.
- Failed PDF refreshes and failed follow-up reads preserve the already loaded, authorized, unexpired copy.
- Share tabs open during the original click, before asynchronous PDF preparation. Popup blocking produces an explicit error.

CI runs the frontend tests, Chromium tests, and an eight-worker/800-share stress test before the full PHP suite.

## Scope

These results cover the repository's local private-storage architecture. They do not verify production infrastructure, actual recipient messaging apps, Safari, physical mobile devices, or multiple servers with separate local disks. Contract expiration and reservation edits intentionally invalidate access under the existing domain rules. Changes have not been deployed.

Repository-wide checks still report unrelated permission/settings test failures and a `forceFormData` TypeScript error in `resources/js/pages/settings/profile.tsx:117`.
