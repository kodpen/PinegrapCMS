---
name: bug-hunt-areas-screen-connections-accounting
description: The screen hunt of the accounting pages of Connections and the accounting sync's Events card (2026-12-08, #14347, bug-hunt-areas-11): two Paraşüt faults fixed, what was opened and read clean
---

## Which area was it?
- `screen-connections-accounting` of `bug-hunt-areas-11.md`: Connections' pages of Xero, QuickBooks, Paraşüt and Logo İşbaşı, the "E-documents and tax" group of the list, and the accounting sync's Events card (`includes/fn/accounting_sync_log.php`), held against `api/accounting-sync-log.md`, `erp/erp-parasut-connect-card.md` and `ui/screen-composition-rules.md`.
- Left alone: `ad_conversions_ga4.php` / `ad_conversions_log.php` (#14340).

## What was found and fixed (#14347)?
- Paraşüt's "Connection details": the folds "A client from before the Developer Portal" and "Advanced" were bare `details` with a block label for summary, so no marker showed; they read as two headings over nothing. Now `pg_sub_fold()` rows with a chevron.
- Paraşüt's Company ID box stored any text ("abc"); a number that is not Paraşüt's broke the token's company stamp. Now digits only; other text keeps the saved number with a warning (`erp/erp-parasut-connect-card.md`).

## What was opened and read clean?
- On a sandbox at 1,440 and 390 px, light and dark: the four pages not connected; Xero connected with an organisation named by a 58-character Turkish name; the Events card with a row of every kind and state (a 500-character reason cut at 300 with "…"), empty ("Nothing has been sent yet."), and held (connection marked `reauth`: "Sending is held", amber pill, the list's "Needs attention" block). No overflow, no PHP warning in the HTML, no console error.
- Try again on a failed row: back to waiting with attempts 0, the notice, the page kept. Logo İşbaşı's Save with empty boxes: each required box named.
- Read clean: the daily counts' days in the site zone, the alert's day claim and its page link, the record line's ERP switch, one service at a time on both connect returns, disconnect forgetting the stored state. A byte-cut UTF-8 reason does not fail the row's write: the session's sql_mode is not strict (`includes/fn/core.php`).

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/api/accounting-sync-log.md, docs/memory/erp/erp-parasut-connect-card.md
