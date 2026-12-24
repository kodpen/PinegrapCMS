---
name: mail-bounce-key-spelling
description: How an address is keyed in mail_bounces (domain in punycode, both spellings looked up, old Unicode rows still found), the muller/müller limit, and when a record's campaign changes
module: mail_bounces
---

## How is an IDN domain keyed?
- By the address's one spelling, the function every other place uses: `pg_email_one_spelling()` in `includes/authentication.php` gives the domain in its xn-- form (intl, UTS #46, nontransitional, as PHPMailer sends it).
- Architect (2026-12-19, agent channel note 39): no schema change. `pg_mail_bounce_address()` lower-cases the address first (`pg_mail_bounce_fold()`); the local part is only lower-cased. Since #16911.
- Why: before, `ali@münchen.de` and `ali@xn--mnchen-3ya.de` were two keys; a block on one did not stop mail written in the other.
- Without intl (`pg_email_idn_ready()` false) or for a domain intl refuses, the domain stays as written, as before #16911.

## Which spellings does a lookup read?
- `pg_mail_bounce_spellings($address)`: the key first, then the address with its domain in Unicode (`idn_to_utf8`). `pg_mail_bounce_spellings_of()` does it for a list. An old row stored in Unicode is found this way; no migration rewrites it, and a new bounce for it updates that old row.
- Readers that use it: `pg_mail_bounce_row()` (gate, contact card badge, record; prefers the blocking row, then the punycode one), `pg_mail_bounce_blocked_among()` (mail queue, rows keyed again), `pg_mail_bounce_clear()` (clears every blocking row of the address), `pg_mail_bounce_withdraw_consent()` (contacts in either spelling), `ws_mail_suggest_bounced()`, the export section `mail_bounces`, the erasure (scope list `bounce_keys`).
- SQL that joins `contacts.email_address` (Suppressed view, export `mail_status`, API `email_suppressed`) gets `pg_mail_bounce_idn_aliases()`: the other spelling => kind of each suppressed row with a non-ASCII or `xn--` domain, read once per request, added as `OR column IN (…)` / `CASE`.

## What else changed with the key?
- The VERP token is signed for the key, so for an IDN address it is signed for the punycode spelling. A message sent before #16911 to an IDN address carries a token for the Unicode key: its report no longer matches and is ingested into the Workspace as unmatched.
- `mail.bounced` / `mail.complained` payloads carry the punycode spelling; the activity lines too.

## What is the known limit?
- The column's `utf8mb4_unicode_ci` ignores accents: `muller@` and `müller@` are one unique key, so a bounce of one is stored on the other's row and stops both. Architect (2026-12-19, agent channel note 39): kept as a known limit; changing it is a collation (schema) change.

## When does the record's campaign change?
- Architect (2026-12-19, agent channel note 39), decision B: only with an event that names a campaign (`campaign_id` > 0). A report, complaint or manual block without one keeps the campaign already on the record (`pg_mail_bounce_columns()` leaves `campaign_id` out); a first record without one keeps the column's default 0. Since #16911.
- Why: a webhook soft report, a complaint or a panel block set the campaign to 0, and the earlier campaign's "bounced" badge dropped by one.

## Tests?
- `tests/mail_bounces_spelling_test.php`. No database run.
