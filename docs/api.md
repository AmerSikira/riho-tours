# Riho Tours API v1 — Integration Guide

Version: v1 · Reviewed: 23 December 2026

This guide describes the API currently implemented in Riho Tours. It is intended for website, plugin, and backend integration developers. Examples use fictional data and a placeholder deployment URL; obtain the real URL and credentials from the application administrator.

## Contents

1. [Quick start](#quick-start)
2. [Authentication](#authentication)
3. [Response conventions and pagination](#response-conventions-and-pagination)
4. [Endpoint directory](#endpoint-directory)
5. [Website content and tour display](#website-content-and-tour-display)
6. [Website reservation enquiries](#website-reservation-enquiries)
7. [Operational arrangements](#operational-arrangements)
8. [Packages](#packages)
9. [Clients](#clients)
10. [Operational reservations](#operational-reservations)
11. [Errors and integration checklist](#errors-and-integration-checklist)

## Quick start

Base URL:

```text
https://YOUR-APP-DOMAIN/api/v1
```

A typical website integration uses three operations:

1. Verify the supplied key with `GET /auth/token/status`.
2. Fetch arrangements, follow pagination, and display entries with published `website_content`.
3. Submit website enquiries with `POST /web-rezervacije`.

Send requests from your website's backend. Keep the API key in server-side configuration. API responses can include customer information and operational data, so your backend should return only the fields needed by the public website.

Set these shell variables for the examples. Substitute your administrator-provided values locally; do not include credentials in shared documentation.

```bash
export RIHO_API_BASE='https://YOUR-APP-DOMAIN/api/v1'
export RIHO_API_TOKEN='YOUR_API_KEY'
export RIHO_PLUGIN_DOMAIN='www.example.com'

curl --fail-with-body "$RIHO_API_BASE/auth/token/status" \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $RIHO_API_TOKEN" \
  -H "X-Plugin-Domain: $RIHO_PLUGIN_DOMAIN"
```

## Authentication

### Administrator setup

In **Postavke**, configure the allowed website domains for the integration user. The settings interface supports up to two domains. Choose **Generiši novi API ključ**, then **Sačuvajte postavke**, and securely copy the displayed key. The user must be active.

Every authenticated request requires:

| Header            | Value                                          |
| ----------------- | ---------------------------------------------- |
| `Accept`          | `application/json`                             |
| `Authorization`   | `Bearer YOUR_API_KEY`                          |
| `X-Plugin-Domain` | An allowed hostname, such as `www.example.com` |
| `Content-Type`    | `application/json` for JSON request bodies     |

`X-Api-Token: YOUR_API_KEY` is supported as an alternative to `Authorization`. A supplied bearer token takes precedence.

Domain matching is exact after lowercasing and trimming. Supply a hostname without a scheme, path, or port. `example.com` and `www.example.com` are separate entries; wildcard matching is not implemented. If `X-Plugin-Domain` is absent, the server checks the hostname from `Origin`, then `Referer`. Explicitly send `X-Plugin-Domain` for server-to-server requests. A `source_domain` field in an enquiry body does not replace this header.

### Issue or replace a token

`POST /auth/token` is the only endpoint that does not require an existing API token or the allowed-domain header.

```json
{
    "email": "integration@example.com",
    "password": "YOUR_PASSWORD"
}
```

Both fields are required. The email must be valid, and the account must be active. Success returns HTTP `200`:

```json
{
    "token_type": "Bearer",
    "access_token": "NEW_API_KEY",
    "user": {
        "id": "11111111-1111-4111-8111-111111111111",
        "name": "Integration User",
        "email": "integration@example.com"
    }
}
```

Issuing a token replaces that user's previous key immediately. Regenerating it through settings also replaces it. There is one current key per user and no expiry time in this API's token flow. An inactive account's key is rejected. Token issuance does not configure allowed domains; those must already be set before authenticated requests can succeed.

### Verify a key

`GET /auth/token/status` returns HTTP `200`:

```json
{
    "valid": true,
    "active": true,
    "message": "API key is valid and active.",
    "user": {
        "id": "11111111-1111-4111-8111-111111111111",
        "name": "Integration User",
        "email": "integration@example.com"
    }
}
```

Invalid credentials return an HTTP error, not `valid: false` with HTTP `200`.

`GET /me` returns the authenticated user's `id`, `name`, and `email` directly, without a `user` wrapper.

These API routes use token and domain authentication. They do not define per-resource permission middleware or read-only token scopes. Treat an integration key as a credential for the operational API, including its write endpoints.

## Response conventions and pagination

- Requests and responses use JSON when the headers above are supplied.
- Resource identifiers are UUID strings. Treat them as opaque values.
- Send date inputs as `YYYY-MM-DD`. Model date fields in responses can be serialized as ISO timestamps; do not assume every date response is date-only. Website display formatting is the consumer's responsibility.
- Monetary model attributes such as package `cijena` are normally decimal strings, for example `"499.00"`. Nested reservation adjustments may be JSON numbers. Preserve decimal precision in your application.
- Single-resource responses contain the resource directly, without a top-level `data` wrapper.
- Create endpoints return `201`; reads and updates return `200`; successful deletes return `204` with no body.
- Resource responses can include audit fields, timestamps, and loaded relationships. Examples below are explicitly abbreviated where they omit fields. Consumers should tolerate additional response fields.
- Operational arrangement, package, client, and reservation deletes use soft deletion. There are no restore endpoints in v1.

All five list endpoints accept `page` and `per_page`. `per_page` defaults to `20` and is clamped to `1–100`. Results are ordered by newest `created_at` first.

Example list request:

```bash
curl --fail-with-body "$RIHO_API_BASE/arrangements?page=1&per_page=20" \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $RIHO_API_TOKEN" \
  -H "X-Plugin-Domain: $RIHO_PLUGIN_DOMAIN"
```

Abbreviated pagination response:

```json
{
    "current_page": 1,
    "data": [],
    "first_page_url": "https://YOUR-APP-DOMAIN/api/v1/arrangements?page=1",
    "from": null,
    "last_page": 1,
    "last_page_url": "https://YOUR-APP-DOMAIN/api/v1/arrangements?page=1",
    "next_page_url": null,
    "path": "https://YOUR-APP-DOMAIN/api/v1/arrangements",
    "per_page": 20,
    "prev_page_url": null,
    "to": null,
    "total": 0
}
```

Stop when `current_page >= last_page`. When requesting the next page, retain your own filter parameters and `per_page`; the returned pagination URLs do not guarantee that query parameters are retained. `total` counts all matching operational records before any website-side publication filtering.

## Endpoint directory

All paths below are relative to `/api/v1`. Every endpoint except token issuance requires authentication and an allowed domain.

| Method      | Path                    | Purpose                                              |
| ----------- | ----------------------- | ---------------------------------------------------- |
| POST        | `/auth/token`           | Issue or replace the user's API key                  |
| GET         | `/auth/token/status`    | Verify key and account status                        |
| GET         | `/me`                   | Read authenticated user                              |
| GET         | `/arrangements`         | List operational tours and published website content |
| POST        | `/arrangements`         | Create an operational tour                           |
| GET         | `/arrangements/{id}`    | Read an operational tour                             |
| PUT / PATCH | `/arrangements/{id}`    | Update an operational tour                           |
| DELETE      | `/arrangements/{id}`    | Soft-delete an operational tour                      |
| GET         | `/packages`             | List pricing/accommodation packages                  |
| POST        | `/packages`             | Create a package                                     |
| GET         | `/packages/{id}`        | Read a package                                       |
| PUT / PATCH | `/packages/{id}`        | Update a package                                     |
| DELETE      | `/packages/{id}`        | Soft-delete a package                                |
| GET         | `/clients`              | List clients                                         |
| POST        | `/clients`              | Create a client                                      |
| GET         | `/clients/{id}`         | Read a client                                        |
| PUT / PATCH | `/clients/{id}`         | Update a client                                      |
| DELETE      | `/clients/{id}`         | Soft-delete a client                                 |
| GET         | `/reservations`         | List operational reservations                        |
| POST        | `/reservations`         | Create an operational reservation                    |
| GET         | `/reservations/{id}`    | Read an operational reservation                      |
| PUT / PATCH | `/reservations/{id}`    | Replace reservation details and traveler rows        |
| DELETE      | `/reservations/{id}`    | Soft-delete an operational reservation               |
| GET         | `/web-rezervacije`      | List website enquiries                               |
| POST        | `/web-rezervacije`      | Submit a website enquiry                             |
| GET         | `/web-rezervacije/{id}` | Read a website enquiry                               |

No API endpoints exist for managing website content, categories, tags, or converting enquiries. Those operations use the authenticated application interface. `/website/...` URLs are application pages, not JSON integration endpoints.

## Website content and tour display

### Read and filter tours

`GET /arrangements` supports `search`, matching `sifra`, `naziv_putovanja`, or `destinacija`. `GET /arrangements/{id}` reads one tour by its operational UUID; there is no lookup-by-slug endpoint.

The list includes operational tours without published website content, and it does not automatically filter inactive tours or packages. A website should:

1. Fetch every needed page.
2. Keep tours where `website_content` is not `null` and its `status` is `published`.
3. Apply its availability policy, for example requiring tour and package `is_active` to be true.
4. Use `website_content.slug` for its own public URL and retain the operational `id` for subsequent requests and enquiries.

Draft or missing website content appears as `website_content: null`. An operational tour's `is_active` and website publication status are independent values.

Abbreviated arrangement detail response:

```json
{
    "id": "22222222-2222-4222-8222-222222222222",
    "sifra": "TOUR-2027-001",
    "naziv_putovanja": "Summer in Sarajevo",
    "destinacija": "Sarajevo",
    "datum_polaska": "2027-06-01T00:00:00.000000Z",
    "datum_povratka": "2027-06-03T00:00:00.000000Z",
    "is_active": true,
    "image": "arrangements/example.jpg",
    "image_url": "https://YOUR-APP-DOMAIN/storage/arrangements/example.jpg",
    "packages": [
        {
            "id": "33333333-3333-4333-8333-333333333333",
            "aranzman_id": "22222222-2222-4222-8222-222222222222",
            "naziv": "Double room",
            "cijena": "499.00",
            "is_active": true
        }
    ],
    "website_content": {
        "title": "Discover Sarajevo",
        "slug": "discover-sarajevo",
        "short_description": "<p>A three-day city break.</p>",
        "long_description": "<h2>Explore the city</h2><p>Trip details.</p>",
        "itinerary": [
            {
                "title": "Arrival",
                "description": "<p>Check in and city walk.</p>"
            }
        ],
        "included_items": ["<p>Two nights in a hotel</p>"],
        "excluded_items": ["<p>Lunch</p>"],
        "excursions": ["<p>Optional guided tour</p>"],
        "categories": ["City breaks"],
        "tags": ["Family", "Summer"],
        "status": "published",
        "main_image_url": "https://YOUR-APP-DOMAIN/storage/website/example/main.jpg",
        "gallery_media": [
            {
                "path": "website/example/gallery.jpg",
                "type": "image",
                "url": "https://YOUR-APP-DOMAIN/storage/website/example/gallery.jpg"
            }
        ]
    }
}
```

### Website field reference

| Field                                            | Shape / meaning                                                                    |
| ------------------------------------------------ | ---------------------------------------------------------------------------------- |
| `title`                                          | Website-facing title                                                               |
| `slug`                                           | Unique lowercase slug, using letters, numbers, and hyphens                         |
| `short_description`, `long_description`          | Rich-text HTML; can be empty or null                                               |
| `itinerary`                                      | Ordered array of `{title, description}`; description is HTML                       |
| `included_items`, `excluded_items`, `excursions` | Arrays of HTML strings                                                             |
| `categories`, `tags`                             | Arrays of names, not taxonomy UUIDs                                                |
| `status`                                         | `published` for content exposed by this API                                        |
| `main_image_url`                                 | Website main image URL, or null                                                    |
| `gallery_media`                                  | Ordered media objects containing `path`, `type`, `url`; type is `image` or `video` |
| `main_image`, `gallery`                          | Raw stored media paths can also be present; prefer the URL fields                  |

Older records may contain null arrays; handle them as empty arrays for display. `image_url` on the arrangement is its operational primary image, with the first operational image as fallback. It is separate from `website_content.main_image_url`.

The arrangement list includes compact `packages`, `images`, and `web_reservations` relationships. Detail responses include full packages plus the selected image/enquiry fields. `web_reservations` contains personal enquiry information; never pass the complete arrangement response directly to a public visitor.

Categories and tags are managed in **Web stranica** and delivered as strings inside published content. To build website filters, collect the unique names from published tours across all pages. The API does not expose the complete registry of unused categories or tags, and it has no category/tag filter query parameters.

Website titles, descriptions, media, categories, and publication status are edited through **Web stranica → Svi aranžmani / Dodaj aranžman**. Creating website content links an existing operational tour; it does not create a new tour. Operational `POST /arrangements` does create a new tour and does not accept `website_content`.

## Website reservation enquiries

Use `POST /web-rezervacije` for a public website's enquiry or booking request. The server creates a website enquiry with `status: "novo"`. It does not create a client, an operational reservation, a payment, or a confirmed booking. Staff process and convert enquiries through **Web stranica → Web rezervacije**.

### Request

```bash
curl --fail-with-body "$RIHO_API_BASE/web-rezervacije" \
  -X POST \
  -H 'Accept: application/json' \
  -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $RIHO_API_TOKEN" \
  -H "X-Plugin-Domain: $RIHO_PLUGIN_DOMAIN" \
  --data '{
    "aranzman_id": "22222222-2222-4222-8222-222222222222",
    "paket_id": "33333333-3333-4333-8333-333333333333",
    "ime": "Sample",
    "prezime": "Traveler",
    "email": "traveler@example.com",
    "broj_telefona": "+38761000000",
    "broj_putnika": 2,
    "napomena": "Please contact me about availability.",
    "source_domain": "www.example.com",
    "source_url": "https://www.example.com/tours/discover-sarajevo",
    "landing_page_url": "https://www.example.com/summer",
    "utm_source": "newsletter",
    "utm_campaign": "summer-2027",
    "payload": {"form_name": "tour-enquiry"}
  }'
```

All accepted body fields are optional/nullable at API validation level. The website should collect the contact details required by its own workflow.

| Field                                                                 | Type and limits                                                                         |
| --------------------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `aranzman_id`                                                         | Existing arrangement UUID, nullable                                                     |
| `paket_id`                                                            | Existing package UUID, nullable; choose a package belonging to the selected arrangement |
| `ime`, `prezime`                                                      | String, max 255 each                                                                    |
| `email`                                                               | Valid email, max 255                                                                    |
| `broj_telefona`                                                       | String, max 50                                                                          |
| `adresa`                                                              | String, max 255                                                                         |
| `broj_putnika`                                                        | Integer, 1–100; defaults to 1 when omitted/null                                         |
| `napomena`                                                            | String                                                                                  |
| `source_domain`                                                       | String, max 255                                                                         |
| `source_url`, `landing_page_url`, `referrer_url`                      | Strings, max 500 each                                                                   |
| `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content` | Strings, max 255 each                                                                   |
| `payload`                                                             | JSON object or array for additional form data                                           |

Source attribution uses `source_domain` first, then the hostname of `source_url`, then `Origin` or `Referer`. `X-Plugin-Domain` authenticates the request but is not used as the attribution fallback. Supply `source_domain` explicitly for consistent attribution.

Abbreviated HTTP `201` response:

```json
{
    "id": "44444444-4444-4444-8444-444444444444",
    "aranzman_id": "22222222-2222-4222-8222-222222222222",
    "paket_id": "33333333-3333-4333-8333-333333333333",
    "ime": "Sample",
    "prezime": "Traveler",
    "broj_putnika": 2,
    "status": "novo",
    "source_domain": "www.example.com",
    "payload": { "form_name": "tour-enquiry" }
}
```

Store the returned `id` as the submission reference. The create response also loads `arrangement` and `package`. Database-default fields that were not explicitly set may appear only when reading the record again.

### Read enquiries

- `GET /web-rezervacije`: paginated list, including compact `arrangement`, `package`, and `converted_reservation` relationships.
- `GET /web-rezervacije/{id}`: one enquiry, with full arrangement/package and compact converted-reservation data.
- `converted_reservation_id` and `converted_at` identify conversion where applicable; the loaded `converted_reservation` includes `id` and `order_num`.
- No search/status filter, update, delete, or conversion endpoint is exposed for enquiries in v1.

There is no idempotency-key or submission deduplication contract. If a POST times out, do not automatically submit it repeatedly; first reconcile whether an enquiry was created. Disable repeated form submission while a request is in progress.

## Operational arrangements

`POST /arrangements` creates a new operational tour. `PUT` and `PATCH /arrangements/{id}` update fields supplied in the request. These endpoints do not save website information or upload images.

| Field                                          | Create validation                   | Update validation                |
| ---------------------------------------------- | ----------------------------------- | -------------------------------- |
| `sifra`                                        | Required, unique string, max 255    | Optional, unique string, max 255 |
| `destinacija`, `naziv_putovanja`               | Required strings, max 255           | Optional strings, max 255        |
| `datum_polaska`                                | Required date                       | Optional date                    |
| `datum_povratka`                               | Required date, on/after departure   | Optional date                    |
| `opis_putovanja`, `plan_putovanja`, `napomena` | Nullable strings                    | Nullable strings                 |
| `trajanje_dana`                                | Nullable integer, minimum 1         | Nullable integer, minimum 1      |
| `tip_prevoza`, `tip_smjestaja`                 | Nullable strings, max 255           | Nullable strings, max 255        |
| `is_active`                                    | Nullable boolean; defaults to true  | Optional boolean                 |
| `subagentski_aranzman`                         | Nullable boolean; defaults to false | Optional boolean                 |
| `supplier_id`                                  | Nullable existing supplier UUID     | Nullable existing supplier UUID  |

Current schema compatibility: although create validation marks some fields nullable, the database requires non-null `opis_putovanja`, `trajanje_dana`, `tip_prevoza`, and `tip_smjestaja`. Include real values for them on creation and avoid setting them to null on update. The create-only return-date ordering rule is not applied by the update validator; integrations should preserve a valid date range themselves.

Example create body:

```json
{
    "sifra": "TOUR-2027-001",
    "destinacija": "Sarajevo",
    "naziv_putovanja": "Summer in Sarajevo",
    "opis_putovanja": "A three-day city break.",
    "datum_polaska": "2027-06-01",
    "datum_povratka": "2027-06-03",
    "trajanje_dana": 3,
    "tip_prevoza": "Bus",
    "tip_smjestaja": "Hotel",
    "is_active": true
}
```

Create and update responses include the operational resource and its `packages`. Published `website_content`, `image_url`, and enquiries are loaded by the GET endpoints, not guaranteed in write responses. Operational payment-term fields can appear in GET responses but are not accepted by these API write validators.

## Packages

A package is a pricing/accommodation option linked to an operational arrangement.

`GET /packages` accepts `aranzman_id` to filter by arrangement, in addition to pagination. It does not filter `is_active` automatically. List responses include compact `arrangement` data; detail/create/update responses load the full arrangement.

| Field                                                                                | Create validation                  | Update validation                  |
| ------------------------------------------------------------------------------------ | ---------------------------------- | ---------------------------------- |
| `aranzman_id`                                                                        | Required existing arrangement UUID | Optional existing arrangement UUID |
| `naziv`                                                                              | Required string, max 255           | Optional string, max 255           |
| `cijena`                                                                             | Required number, minimum 0         | Optional number, minimum 0         |
| `opis`                                                                               | Nullable string                    | Nullable string                    |
| `smjestaj_trosak`, `transport_trosak`, `fakultativne_stvari_trosak`, `ostalo_trosak` | Nullable numbers, minimum 0        | Nullable numbers, minimum 0        |
| `is_active`                                                                          | Nullable boolean; defaults to true | Optional boolean                   |

Example create body:

```json
{
    "aranzman_id": "22222222-2222-4222-8222-222222222222",
    "naziv": "Double room",
    "opis": "Price per traveler.",
    "cijena": 499.0,
    "is_active": true
}
```

## Clients

`GET /clients` accepts `search`, matching first name, last name, document number, email, phone, or city. These endpoints return client resources directly and do not upload client photos.

| Field                      | Create validation             | Update validation             |
| -------------------------- | ----------------------------- | ----------------------------- |
| `ime`, `prezime`, `adresa` | Required strings, max 255     | Optional strings, max 255     |
| `broj_telefona`            | Required string, max 50       | Optional string, max 50       |
| `broj_dokumenta`, `city`   | Nullable strings, max 255     | Nullable strings, max 255     |
| `datum_rodjenja`           | Nullable date                 | Nullable date                 |
| `email`                    | Nullable valid email, max 255 | Nullable valid email, max 255 |

Example create body:

```json
{
    "ime": "Sample",
    "prezime": "Traveler",
    "adresa": "Example Street 1",
    "city": "Sarajevo",
    "broj_telefona": "+38761000000",
    "email": "traveler@example.com"
}
```

## Operational reservations

These endpoints create and maintain operational booking records with travelers and payment details. Public website forms should normally submit enquiries through `/web-rezervacije` instead.

`GET /reservations` accepts `search`, matching the stored traveler-name summary, email, or phone. Responses load `arrangement` and `reservation_clients` with nested `client` and `package`. List responses use compact related objects; detail responses also include `contract_template` (`id`, `name`, `template_key`, `version`).

### Create and update body

Both `POST /reservations` and **PUT/PATCH** `/reservations/{id}` require the full reservation payload described here. Updates replace the existing traveler/package rows; they are not partial updates to individual travelers. Existing linked client records are updated when their IDs are supplied; travelers without an ID create clients. The first traveler supplies the reservation's primary client/contact information. Passenger count is calculated from `klijenti`.

| Field                   | Validation / behavior                                  |
| ----------------------- | ------------------------------------------------------ |
| `aranzman_id`           | Required existing arrangement UUID                     |
| `contract_template_id`  | Nullable existing contract template UUID               |
| `status`                | Required: `na_cekanju`, `potvrdjena`, or `otkazana`    |
| `placanje`              | Required: `placeno`, `na_rate`, or `na_odgodeno`       |
| `nacin_uplate`          | `bank`, `cash`, or null; send explicitly               |
| `broj_fiskalnog_racuna` | Nullable string, max 100                               |
| `broj_rata`             | Required for `na_rate`; integer, 2–36                  |
| `rate`                  | Required array for `na_rate`; otherwise stored as null |
| `napomena`              | Nullable string                                        |
| `klijenti`              | Required non-empty array of traveler objects           |

Each `klijenti` traveler accepts:

| Field                                                                                 | Validation / behavior                                          |
| ------------------------------------------------------------------------------------- | -------------------------------------------------------------- |
| `id`                                                                                  | Optional existing client UUID; selects a client to update      |
| `ime`, `prezime`, `adresa`                                                            | Required strings, max 255 each                                 |
| `broj_telefona`                                                                       | Required string, max 50                                        |
| `paket_id`                                                                            | Required non-deleted package UUID belonging to `aranzman_id`   |
| `broj_dokumenta`                                                                      | Nullable string, max 255; send explicitly, null if absent      |
| `datum_rodjenja`                                                                      | Nullable date; send explicitly, null if absent                 |
| `email`                                                                               | Nullable valid email, max 255; send explicitly, null if absent |
| `dodatno_na_cijenu`, `popust`, `boravisna_taksa`, `osiguranje`                        | Nullable numbers, minimum 0; default to 0                      |
| `doplata_jednokrevetna_soba`, `doplata_dodatno_sjediste`, `doplata_sjediste_po_zelji` | Nullable numbers, minimum 0; default to 0                      |

Compatibility note: the current save implementation directly reads `nacin_uplate` and the three nullable traveler keys identified above. Include them explicitly even when their value is null. Client `city`, photos, and `ime_na_predracunu_racunu` are not supported by this API reservation validator.

Example complete reservation body:

```json
{
    "aranzman_id": "22222222-2222-4222-8222-222222222222",
    "contract_template_id": null,
    "status": "na_cekanju",
    "placanje": "na_odgodeno",
    "nacin_uplate": null,
    "napomena": "Contact traveler before confirmation.",
    "klijenti": [
        {
            "ime": "Sample",
            "prezime": "Traveler",
            "adresa": "Example Street 1",
            "broj_telefona": "+38761000000",
            "broj_dokumenta": null,
            "datum_rodjenja": null,
            "email": "traveler@example.com",
            "paket_id": "33333333-3333-4333-8333-333333333333"
        }
    ]
}
```

For installment payments (`placanje: "na_rate"`), include `broj_rata` and a `rate` array. Each row accepts nullable dates `datum_predracuna`, `datum_uplate`, `datum_avansne_fakture` and nullable non-negative numbers `iznos_predracuna`, `iznos_uplate`, `iznos_avansne_fakture`. Amounts are normalized to decimal strings with two places. Supply a row per installment so the schedule matches your declared count. Reservation updates invalidate an existing generated contract copy; the JSON update endpoint does not itself return a newly generated PDF.

## Errors and integration checklist

Always inspect the HTTP status before processing a successful response shape.

| HTTP status | Meaning                                                               |
| ----------- | --------------------------------------------------------------------- |
| `200`       | Successful read, update, or token issuance                            |
| `201`       | Resource created                                                      |
| `204`       | Resource deleted; do not parse a JSON body                            |
| `401`       | Missing/invalid token, inactive account, or invalid login credentials |
| `403`       | No allowed domains configured, or request domain is not allowed       |
| `404`       | Resource or route not found, including soft-deleted resource lookups  |
| `422`       | Request validation failed                                             |
| `5xx`       | Server failure; retain request context and contact the administrator  |

Authentication/domain errors return one of these messages:

```json
{ "message": "API token is required." }
```

```json
{ "message": "Invalid API token." }
```

```json
{ "message": "No allowed domains configured for this API key." }
```

```json
{ "message": "Request domain is not allowed for this API key." }
```

Token issuance with invalid credentials returns HTTP `401` and `{"message":"Invalid credentials."}`.

Illustrative validation error; wording may depend on the server's language settings:

```json
{
    "message": "The email field must be a valid email address.",
    "errors": {
        "email": ["The email field must be a valid email address."]
    }
}
```

Nested errors use dotted keys such as `klijenti.0.paket_id`.

Before handing over an integration, verify:

- The administrator has supplied the correct HTTPS API base URL, key, and exact allowed hostname.
- The key-status endpoint succeeds from the integration backend.
- All list pages are fetched, keeping filters and page size in subsequent requests.
- Public tour data is selected from published website content, with the intended active/availability policy.
- Public responses exclude enquiry/customer data and internal package costs.
- An enquiry submission stores its returned UUID and is presented as a request awaiting staff handling.
- Validation errors are shown usefully, and failed/uncertain POSTs are not blindly retried.

This guide documents v1 as implemented; it does not add new API functionality. Confirm deployment-specific URLs and operational conventions with the administrator before using write endpoints against live data.
