---
name: mail-bounces-hunt
description: Bug hunt of the bounce record and the send gate (2026-12-19): mail_bounces.php, mail_bounce_report.php, mail_webhook.php; three faults fixed, what read clean, what was left
module: mail_bounces
---

## What was the area?
- `includes/fn/mail_bounces.php` (record, soft window, gate, VERP, DSN match), `includes/fn/mail_bounce_report.php` (campaign counts, Suppressed view, export column, card badge, "Allow again") and `includes/fn/mail_webhook.php`. The screens (`mail-bounce-screens-hunt.md`) and the webhook readers (`mail-transport-webhooks-hunt.md`) were hunted before; their finds were not repeated.

## What did it fix? (tests in `tests/mail_bounces_hunt_test.php`)
- A soft bounce on an address a hard bounce, complaint or manual block stopped wrote its own source, message id and campaign over the block's. The campaign the hard bounce came from lost it from its "bounced back" count (a webhook's soft report has no campaign). Now it moves `last_at` only (`pg_mail_bounce_columns()`), as `mail-bounces.md` said.
- Two first reports of one address at once: the second, computed from no row, wrote itself over the first with `ON DUPLICATE KEY UPDATE`; a soft one lifted a hard block. Now `INSERT IGNORE`, and the one that finds the row re-reads it and adds itself to it.
- An address with a non-ASCII capital (`ali@ŞIRKET.com.tr`) kept it in its key (`strtolower()`), while SQL (`utf8mb4_unicode_ci`) found the stored `ş` row: `pg_mail_bounce_blocked_among()` answered with the stored spelling, `pg_mail_bounce_split()` looked up the other, and the queue sent the mail. The key now uses `mb_strtolower()` and the gate keys the rows again.
- #16726: `mb_strtolower('İ')` gives `i` + U+0307, which unicode_ci ignores, so `ali@ŞİRKET.com.tr` found the `şirket` row but was keyed `şi̇rket` and sent. The key now folds `i` + U+0307 to `i`, and `ς` to `σ` (PHP 8.3+ lowers a word-final `Σ` to `ς`; the collation holds them equal). Dotless `ı` stays its own letter, as in the collation.

## What read clean?
- Key: trim and case, plus-addressing kept apart (another mailbox), `,` `;` `<>` refused. Soft window from `first_at`, third within 30 days, a cleared record starting afresh, hard after soft, complaint after a clear.
- `pg_mail_bounce_withdraw_consent()`: `opt_in = 0` and one refused `email`/`marketing` row, source `complaint`, per opted-in contact; a repeat complaint writes nothing more.
- Gate: To only (Cc/Bcc not gated, as decided), a mixed list keeps the rest, every queued mail is gated whatever its purpose, `pg_mail_bounces_ready()` before the upgrade.
- VERP: HMAC over ref and the keyed recipient with `ENCRYPTION_KEY`, `hash_equals`, a token copied onto another address fails, no return path without a "Reads bounces" box or with more than one `to`; a report naming its recipient is matched to it alone.
- Webhooks: URL key and signatures by `hash_equals`, stale answer 200, replay ids prefixed per transport, unknown event or address ignored with 200, no secret or body logged.
- "Allow again": `validate_token_field()`, contact access, address read from the contact, activity line with the user.

## What was left?
- An IDN domain written in Unicode (`münchen.de`) and its punycode (`xn--mnchen-3ya.de`) are two keys; a report in one spelling does not stop mail written in the other. Folding to punycode would break the Suppressed view's SQL match with `contacts.email_address`.
- `utf8mb4_unicode_ci` folds accents: `muller@` and `müller@` share the unique key, so a bounce of one is stored on the other's row. A schema (collation) question.
- Two reports for a stored row at once still read, compute and update apart; a soft count can miss one. Rare, and no block is lifted by it.
- A row below the soft limit is not reset by "Allow again" or a resubscribe (`pg_mail_bounce_clear()` acts on a block only).

Related: docs/memory/core/mail-bounces.md, docs/memory/workflow/bug-hunt.md
