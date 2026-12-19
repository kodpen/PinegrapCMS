---
name: connections-accounting-provider-gate
description: Xero, QuickBooks and Paraşüt keep the gate of Site Settings › Accounting on Connections and connect.php (connections_accounting_may_manage()); today it passes every manager (#17020)
module: connections_screen
---

## Which providers carry the Accounting gate?
- Xero, QuickBooks and Paraşüt: `pg_connections_provider_place()` answers a `#settings/accounting/` place. Marketplaces: `connections-marketplace-provider-gate.md`. Google, Microsoft, GitHub, Dropbox answer '' and stay open to a manager.
- Architect (2026-12-20, agent channel message 4510): the rule of decision 4490 applies to the Accounting group: an account provider set up for one place keeps that place's gate, the function the place's own page on Connections asks, called, never copied; existing connections and applications are not touched, no data step.

## How is the gate asked?
- `connections_accounting_may_manage()` (in `includes/fn/connections_screen.php`, moved from `connections.php` so `connect.php` reaches it): `pg_settings_may_open('accounting', $user)`. Xero's and QuickBooks' pages and the e-document writes ask the same.
- `pg_connections_provider_categories($user)` hands it to the pure `pg_connections_provider_may_use()` as `array('accounting' => bool)`.

## When does it close?
- Not today: the Accounting category has no gate of its own, so `pg_settings_may_open('accounting')` passes every role 0-2, and Connections is for managers. The ERP switch (`erp_enabled`) does not close it. The fix makes the rows, drawers and writes follow that gate the day it narrows; nothing a manager sees changed.

## Where does it apply?
- `connections.php`: `$providers` filtered once (row, drawer, search, counts, attention block); a registry row read from an account provider's accounts (Xero's, QuickBooks' books) asks `pg_connections_screen_service_may_use()`. Paraşüt's registry row keeps its `found_at`.
- Writes `save_app`, `check`, `disconnect` and `connect.php`'s connect POST and callback GET: `pg_connections_provider_gate()`, "Access denied", logged as "access denied to erp".

## The provider groups checked (#17020)
- Gated: marketplaces (Marketplaces screen), Xero, QuickBooks, Paraşüt (Accounting).
- Needs no gate: Google and Microsoft (mail, backups, calendar, sign-in, analytics), Dropbox (backups and the file picker), GitHub (its only place is its page on Connections). Apple has no account row; an MCP server's built provider is refused by connect.php's form.

Tests: `tests/connections_accounting_gate_test.php`.

Related: docs/memory/ui/connections-marketplace-provider-gate.md, docs/memory/ui/connections-registry-hunt.md, docs/memory/api/xero-connection.md
