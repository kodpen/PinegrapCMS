---
name: tax-zones-first-use
description: Plan, steps TZ1-TZ3: All Tax Zones says what a zone covers, the tax lookup names its winner, a zone on a country with none of its states covers the whole country (owner, poll 29)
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

## Which rules hold?
- Owner (2026-12-02, poll 29, `workflow/decisions-made-product-147.md`): a zone that lists a country and none of its states covers the whole country, for an address whose state no zone names; a zone that names the state wins as before. Tax and shipping zones alike.
- A zone decides whether tax is charged, a zone of 0 too; a product's own rate changes only the rate (`commerce/product-tax-rate.md`). No rate and no link is rewritten; no column, no table.
- Architect (2026-12-02): of several tax zones that match an address on one level the oldest (lowest id) is charged. It gives the unordered read an order.
- A mark warns and never refuses: a zone being prepared is saved as before.

## Which steps?
- TZ1 (M) The tax zone list's Countries and States, the mark for no country, the field names, the lookup's order and state: `tax-zones-first-use-tz1.md`. Opened on a sandbox.
- TZ2 (M) The rule of poll 29 in both lookups and the ERP, the update's notice, the tax zone form's help line and its notice of an overlap: `tax-zones-first-use-tz2.md`. After TZ1. Opened on a sandbox.
- TZ3 (S) The shipping screens: the help line, the mark for a state with no country, Countries and States on All Shipping Zones: the same file. After TZ2 and the shipping screens' bug hunt (#12937). Opened on a sandbox.

## Close-out
- TZ1 corrects `ui/list-table-quick-edit-tax-zones.md` and `ui/tax-zone-shared-form.md`, TZ2 `commerce/product-tax-rate.md`, `commerce/place-packs.md` and `erp/erp-tax-names-zones-and-second-tax.md`, TZ3 `ui/zone-no-country-and-fee-help.md`. The worker of the step that lands last deletes the plan's three files.

Related: docs/memory/commerce/product-tax-rate.md, docs/memory/ui/tax-zone-shared-form.md, docs/memory/ui/zone-no-country-and-fee-help.md, docs/memory/workflow/decisions-made-product-147.md
