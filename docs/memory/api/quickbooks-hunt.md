---
name: quickbooks-hunt
description: Bug hunt of the QuickBooks connection and sync driver (2026-12-19): a 200 with a Fault, names with a colon, an inactive item's name; what read clean, what was left
module: quickbooks, accounting_sync_quickbooks
---

## What was read?
- `includes/fn/quickbooks.php`, `quickbooks_page.php`, `accounting_sync_quickbooks.php`, the token renewal in `connect.php` (`pg_connect_refresh()`, `pg_connect_api()`) and the page's gate and token in `connections.php`. Earlier hunts of the shared queue: `commerce/accounting-sync-hunt.md`.

## What was fixed? (PR #16947)
- QuickBooks answers some refusals with HTTP 200 and a Fault (Intuit's error-code page; a query it cannot run answers 4002 so). The driver read such a lookup as "no customer" or "no item" and made a second one, and a void so answered as done. `quickbooks_call_answer()` now makes a 200 with a Fault a 400 with QuickBooks' words, for the driver's calls and `quickbooks_get()` (the page's reads).
- A customer whose name, company or given or family name had a colon, tab or line break ("Acme: Istanbul") failed for good: QuickBooks refuses them in those fields. `pg_accounting_sync_quickbooks_name_text()` makes a colon " - " and a tab or line break a space; an SKU with a tab or line break is named `pg-<id>`, as one with a colon was.
- A product whose item name was held by an item made inactive in QuickBooks failed every sale: the name query does not find inactive items, and the create answered 6240. The item is now made once more under `<name> (pg-<id>)` (`pg_accounting_sync_quickbooks_item_name_again()`), requestid apart, and paired under it.

## What read clean?
- The token renewal under its lock keeps the new refresh token (Intuit's rolls after 24 h); a 401 renews once and repeats, harmless for writes carrying a requestid.
- The page's three saves: Site Settings › Accounting gate and the token in `connections.php`, the company check (`quickbooks_form_realm_matches()`), accounts and codes read again on save. Errors carry only QuickBooks' Fault words, no token or secret.
- Amounts: stored in hundredths for every currency (`commerce/market-currency-whole-units.md`), so `/100` is right; lines, discount, the gift card line, US TAX/NON and the TaxLine sums agree with the line amounts.
- requestid on every write, void and delete with the current SyncToken, the call spacing.

## What was left?
- An ERP receipt settling two invoices booked only the first settlement, in both drivers (`ORDER BY s.id LIMIT 1`): fixed by #16955, QuickBooks one Payment with a line per invoice, Xero a Payment per settlement (`quickbooks-sync-driver.md`, `xero-sync-driver.md`).
- Not tried live: no Intuit keys; the 200-with-Fault shape and the name rules come from Intuit's pages and integrators' notes.
