---
name: shipping-lists-saved-notice
description: All Shipping Methods and All Shipping Arrival Dates say what was created, saved or deleted; how the sentence reaches the list, what replaces it, which neighbouring list is still silent
---

## What does the list say after Create, Save and Delete?
- "The shipping method has been created / saved / deleted." and "The arrival date has been created / saved / deleted.", as All Tax Zones, containers, ship date adjustments and verified addresses do. Before, the list came back without a word.
- `add_*.php` and `edit_*.php` leave it with `add_notice()` on the list's liveform (`view_shipping_methods`, `view_arrival_dates`); the list prints `output_notices()` and calls `remove_form()`, so it shows once.

## When is it not that sentence alone?
- A method saved with no zone: the No zone warning stands above it (`shipping-method-no-zone-and-fee-help.md`).
- An arrival date whose cut-offs were partly left out: the edit screen opens with its own notice, and the list is told nothing.

## Which list is still silent?
- All Shipping Zones (`add_zone.php`, `edit_zone.php`, `view_zones.php`): it says only the no-country warning.

Tests: `tests/shipping_saved_notice_test.php`.

Related: docs/memory/ui/tax-zone-overlap-notice.md, docs/memory/ui/arrival-date-shared-form.md
