---
name: bug-hunt-areas-quickbooks-connection
description: Bug hunt of the QuickBooks connection and its Connections page (2026-12-06, PR #13892): the three faults fixed, what read clean
module: quickbooks, quickbooks_page
---

## What was read?
- `includes/fn/quickbooks.php`, `quickbooks_page.php`, the QuickBooks provider and purpose, and the QuickBooks branch of `connections.php` (the saves, Disconnect, the return from Intuit's sign-in), with `tests/quickbooks_test.php`.
- The accounting sync was left out: hunted before (`bug-hunt-areas-accounting-sync.md`).

## What was fixed?
- A page of "Connection details" opened before the company changed saved its account and tax code choices against the new company: the ids are small numbers in every company, so they passed the reread. The forms now carry the company and the save refuses another (`quickbooks_form_realm_matches()`).
- A reconnect whose return named no realmId kept the old company and its accounts with a token that may reach another one; it now keeps no company and the page asks to connect again (`quickbooks_state_connected()`).
- A reconnect to the same company whose company read failed wiped its country: a US company became non-US and its sales waited for a tax match no code could give. What was read before now stays.

## What read clean?
- Disconnect revoking the token and keeping only the environment and addresses; the realm checked by pattern on the return; the environment locked while connected; the discovery addresses taken only from HTTPS intuit.com; accounts reread and refused off their role on save; tax pairings keyed by the realm; one accounting service at a time.

## What was not tried?
- No call to an Intuit sandbox (no test keys) and no database run: unit tests of the pure parts only.
