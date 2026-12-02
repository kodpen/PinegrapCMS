---
name: tax-zones-first-use
description: Plan, steps TZ1-TZ2: All Tax Zones says which countries and states a zone covers, a zone with no country is marked, the tax lookup names its winner; TZ2 waits for poll 29
---

## What is this plan?
- A panel tour of Commerce › Tax Zones (2026-12-02, 1440 and 375 px). The list, Create Tax Zone and Edit Tax Zone are in the look, fit a phone and save well. What a zone covers and which zone taxes an address is said nowhere.

## What did the tour find?
- All Tax Zones shows Name, Tax Rate and Last Modified: the countries and states of a zone are seen only by opening it, so two zones on one country are not noticed.
- `get_tax_rate_for_address()` (`includes/fn/forms.php`) reads the zones of the buyer's country with no ORDER BY and takes the first: with two zones on one country the winner is not stated.
- It reads the state's zones by the state's code alone, so a zone that names another country's state of the same code matches too (WA is Washington and Western Australia). `get_valid_zones_for_destination()` reads them by the state's id.
- A tax zone saved with no country taxes nobody and nothing says so; the shipping zone form marks it (`ui/zone-no-country-and-fee-help.md`).
- The form's fields read "Allowed Countries" and "Allowed States": shipping words on a tax form.
- A zone that lists a country and none of its states matches no buyer whose state is known (`commerce/place-packs.md`): a shop that adds Turkey's provinces as states loses the tax of its "Türkiye" zone, and a shipping zone its methods. No screen says so.
- A zone with a state and no country matches no address either (both lookups start from the country), yet the shipping zone form's mark counts a state as a member.

## What waits for the owner?
- Poll 29 (agent channel, message 417, 2026-12-02): whom a zone covers that lists a country and none of its states: the whole country (recommended; a zone that names the state still wins) or nobody as today, with warnings. TZ2 is written from the answer.

## Which rules hold?
- A zone decides whether tax is charged, a zone of 0 too; a product's own rate changes only the rate (`commerce/product-tax-rate.md`). No rate and no link is rewritten; no column, no table.
- Architect (2026-12-02): of several zones that match an address the oldest (lowest id) is charged. It gives the unordered read an order; nothing else changes on a running site.
- A mark warns and never refuses: a zone being prepared is saved as before.

## Which steps?
- TZ1 (M) The tax zone list's Countries and States, the mark for no country, the field names, the lookup's order and state: `tax-zones-first-use-tz1.md`. Opened on a sandbox.
- TZ2 The rule of poll 29 on both zone forms and both lookups, the notice of an overlap on the tax zone form, the shipping mark for a state with no country, Countries and States on All Shipping Zones. After the answer, after TZ1 and after the shipping screens' bug hunt (#12937). The architect writes its file.

## Close-out
- TZ1 corrects `ui/list-table-quick-edit-tax-zones.md`, `ui/tax-zone-shared-form.md` and `commerce/product-tax-rate.md`. The worker of the step that lands last deletes the plan's files.

Related: docs/memory/commerce/product-tax-rate.md, docs/memory/ui/tax-zone-shared-form.md, docs/memory/ui/zone-no-country-and-fee-help.md, docs/memory/commerce/place-packs.md
