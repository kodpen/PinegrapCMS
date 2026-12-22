---
name: order-returns-carrier-names
description: How a return's carrier is read (key, name, alias, any letter case) and finds its latest return code: pg_return_carrier() and pg_return_carrier_with_code(), used by the Workspace change card
module: returns
---

## May a return's carrier be given by its name?
- Yes, everywhere a return stores one: `pg_return_carrier()` (`includes/fn/returns.php`) keeps the site's key for a carrier's key, whole name or alias, in any letter case, Turkish capitals too ("YURTİÇİ KARGO" is `yurtici`). `pg_return_move()` stores through it.
- Words inside a longer text are not read: "Aras Ekspres" stays the text that was sent.

## Where does its return code come from?
- `pg_return_carrier_with_code($value, $codes)` answers the carrier as stored and its code from `pg_return_approval_codes()`, '' for none. A carrier the site does not know keeps its text and finds its code in any letter case.
- The approval form's suggestion (`pg_return_approval_defaults()`) and the Workspace change card (`ws_ai_store_return_options()`) read through it. An earlier approval kept with the carrier's name counts as that carrier's.

## What did it fix?
- A return approved from a change card with "Yurtiçi Kargo" kept the text: the customer's approval mail had no return code and Create Return Label found no service for it (issue #17760).

## Tested?
- `tests/returns_test.php`, `tests/workspace_ai_store_kinds_test.php`.

Related: docs/memory/commerce/order-returns-panel.md, docs/memory/workspace/pinegrap-ai-store-writes.md, docs/memory/commerce/shipment-label-returns.md
