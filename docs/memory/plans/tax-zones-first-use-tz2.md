---
name: tax-zones-first-use-tz2
description: Steps TZ2 and TZ3 of tax-zones-first-use: a zone that lists a country and none of its states covers the whole country (owner, poll 29): both lookups, the ERP, the update's notice, the forms
---

## What is decided?
- Owner (2026-12-02, agent channel poll 29, `workflow/decisions-made-product-147.md`): "Ülkenin tamamını". The whole-country zone is for an address whose state no zone names; a zone that names the state wins as before.

## TZ2 (M): how do the lookups read a zone?
- `get_tax_rate_for_address()` (`includes/fn/forms.php`), `get_valid_zones_for_destination()` (`includes/fn/ecommerce.php`), `includes/erp/products.php`. After TZ1 has landed: both change the tax lookup.
- For a country, a zone is "whole" when it lists the country and no `states` row of it; it "names" a state when it lists the country and that state. A zone with a state and no country matches nothing, as before.
- One pure function gives the zones of an address in order, for both lookups: a known state takes the zones that name it and, when there is none, the whole zones; no state or an unknown one takes the whole zones first, then every zone that lists the country. Within a level the oldest first.
- Tax takes the first, shipping all of them. A known state that no zone names, in a country with no whole zone, is still in no zone.
- ERP: `erp_zone_state()`, `erp_country_has_state_zones()`, `erp_store_zone_rate()` and `erp_account_zone_rate()` answer as the checkout does for the same address (`erp/erp-tax-names-zones-and-second-tax.md`): a state no zone names takes the whole zone's rate where there is one, 0 where there is none.
- Tests of the pure function (each level, both kinds of state, two zones on a level) and of the ERP's readers with and without a whole zone.

## TZ2: what does the update tell, and the tax zone form say?
- One upgrade step of the open version, no schema: it finds the tax zones and shipping zones that list a country which has states and none of them, and tells once, the way a changed EU rate is told (`commerce/tax-line-rate-renewal-import.md`): a bell line for role 0, a queued mail to the administrators, a Site Log line, naming each zone and country. A site with no such zone is told nothing.
- Tax zone form, under States: "Leave a country's states unchosen to cover the whole country. Choose states to cover only those."
- Tax zone form, a notice that warns and never refuses, on Edit and once on the list after a save: for each country or state another tax zone covers on the same level, the other zone's name and which of the two is charged (the older).
- After Create, Save and Delete the list says so in a notice, as All Product Attributes does.
- Sandbox, 1440 and 375 px: a checkout address in a state no zone names, with and without a zone on the country alone; a state a zone names; the form's line and notices; the step with and without such a zone.
- Memory: `commerce/product-tax-rate.md`, `commerce/place-packs.md` (the reason it gives no longer holds), `erp/erp-tax-names-zones-and-second-tax.md`, `ui/tax-zone-shared-form.md`.

## TZ3 (S): what changes on the shipping screens?
- `includes/forms/zone_form.php`, `includes/fn/zone_list_edit.php`, `view_zones.php`, `add_zone.php`, `edit_zone.php`. After TZ2 and after the shipping screens' bug hunt (#12937) have landed.
- The form's help line under States, in TZ2's words. The `No country` mark shows whenever no country is chosen, a state or not: the sentence is "No country is chosen: this zone matches no address." (form, the warning after a save, the list's pill; `ui/zone-no-country-and-fee-help.md`).
- All Shipping Zones: Countries and States columns as TZ1 gave All Tax Zones, from the same helper.
- Tests: `tests/zone_form_test.php`, `tests/zone_list_edit_test.php`. Sandbox, 1440 and 375 px, light and dark.

Related: docs/memory/plans/tax-zones-first-use.md, docs/memory/plans/tax-zones-first-use-tz1.md, docs/memory/workflow/decisions-made-product-147.md, docs/memory/erp/erp-tax-names-zones-and-second-tax.md
