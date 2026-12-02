# Internal partner stats endpoint

Read-only, machine-to-machine endpoint used by the Repostit **admin-only** growth dashboard
(Firebase callable). It returns aggregate click and conversion numbers per partner tracking
code. It is not linked from any page and must never be called from a browser.

```
GET {partnersBase}/internal/partner-stats?codes=CODE1,CODE2
X-Growth-Read-Key: <GROWTH_PARTNER_READ_KEY>
```

- `partnersBase`: production `https://partners.repostit.io`; staging is the Numok staging
  Railway URL (`PortalEnvironment::baseUrl()`, i.e. `APP_URL` with `APP_ENV=staging`).
- The route is dispatched in `public/index.php` **before** `session_start()`: no session cookie
  is sent and no `portal_sessions` row is written. Every response carries `Cache-Control: no-store`.

## Configuration (Railway environment variable)

| Variable | Where | Value |
| --- | --- | --- |
| `GROWTH_PARTNER_READ_KEY` | Numok Railway service (production and staging separately) | random secret, **48+ characters** |

1. Generate a value per environment, e.g. `openssl rand -base64 48 | tr -d '\n/+='` (about 64 chars).
   Use a different value for staging and production.
2. Set it as `GROWTH_PARTNER_READ_KEY` on the matching Railway service and redeploy.
3. Set the **same value** as the Firebase secret `GROWTH_PARTNER_READ_KEY` in the matching
   Repostit project:
   - staging portal -> `firebase functions:secrets:set GROWTH_PARTNER_READ_KEY --project repostit-dev`
   - production portal -> `firebase functions:secrets:set GROWTH_PARTNER_READ_KEY --project repostit-91b0e`
   then redeploy the callable that reads it.
4. Rotate by setting a new value on both sides; the old value stops working immediately on the
   Numok side after redeploy.

The endpoint fails closed: if the variable is unset or shorter than 32 characters it answers
`503 {"error":"Not configured"}`.

## Request rules

| Case | Response |
| --- | --- |
| Method other than GET | `405 {"error":"GET required"}` |
| Key not configured / shorter than 32 chars | `503 {"error":"Not configured"}` |
| Missing or wrong `X-Growth-Read-Key` (compared with `hash_equals`) | `401 {"error":"Unauthorized"}` |
| `codes` missing, empty segment, invalid code, more than 100 unique codes | `400 {"error":"..."}` |

`codes` is comma separated; each code is trimmed, must match `^[A-Za-z0-9][A-Za-z0-9_-]{2,49}$`,
and duplicates are collapsed (1..100 unique codes). Each code is matched **exactly
(case-sensitive)** against `partner_programs.tracking_code` or
`creator_tracking_aliases.tracking_code`; an alias resolves to its partner program. A direct
tracking code wins over an alias with the same text. Case-sensitive matching is deliberate: it
is the same rule Repostit uses to attribute signups to a referral code, so a code stored with
the wrong case shows up as `found: false` instead of showing Numok numbers next to 0 signups.
(The SQL `IN` runs on the case-insensitive collation; rows whose spelling differs are dropped in
`PartnerStats::build()`.)

## Response (200)

```json
{
  "generatedAt": "2026-12-02T10:00:00Z",
  "partners": {
    "CODE1": {
      "found": true,
      "trackingCode": "CURRENT_CODE",
      "programStatus": "active",
      "partnerStatus": "active",
      "joinedAt": "2026-10-01T08:12:00Z",
      "clicks": { "total": 120, "last30Days": 40, "byDay": [ { "day": "2026-11-30", "clicks": 3 } ] },
      "conversions": {
        "count": 4, "customers": 3,
        "firstAt": "2026-10-03T09:00:00Z", "lastAt": "2026-11-29T18:00:00Z",
        "byCurrency": { "usd": { "amount": 116, "commission": 23.2, "pending": 5.8, "payable": 0, "paid": 17.4, "rejected": 0 } }
      }
    },
    "UNKNOWN": { "found": false }
  }
}
```

- Keys under `partners` are the codes exactly as sent. Numbers are per partner program (all its
  codes and aliases together); two codes of the same program get identical numbers.
- `clicks.byDay`: UTC days with at least one click in the last 120 days (today included), ascending.
  `last30Days` is a rolling 30 x 24 h window.
- `conversions.count` / `customers` / `firstAt` / `lastAt` / `byCurrency.*.amount` count rows with
  `status <> 'rejected' AND amount > 0` (`customers` = distinct non-null `customer_key`).
- `byCurrency.*.commission` = commission of all non-rejected rows; `pending`, `payable`, `paid`,
  `rejected` = commission per status. Currency keys are lowercase; amounts are rounded to cents.
- All timestamps are ISO 8601 UTC. No emails, names, customer keys, IPs, user agents or payment
  ids are ever returned.

Implementation: `src/Controllers/PartnerStatsController.php` (7 batched, parameterized queries,
2 when no code matches) and `src/Services/PartnerStats.php` (parsing, key check, response shaping).
Tests: `tests/partner-stats.php`, run via `php tests/run-unit.php`. The controller runs in an
isolated process against an in-memory database stub (`tests/fixtures/partner-stats-request.php`),
and the real `public/index.php` entry point runs against a temporary copy with stub
`vendor/autoload.php`, `config/config.php`, database and session handler
(`tests/fixtures/partner-stats-router.php`): the stats route must answer without constructing the
portal session handler, while other routes still reach it. CLI PHP cannot observe response
headers, so confirm on staging with `curl -i` that there is no `Set-Cookie` and that
`Cache-Control: no-store` is present.
