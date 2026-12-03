---
name: bug-hunt-areas-tax-zones-first-use
description: Bug hunt of tax zones after plan tax-zones-first-use TZ1-TZ3 (2026-12-03): the address lookup, the whole-country rule, the tax zone form, All Tax Zones, the ERP readers, the 11.0.301 notice
---

## Which area was hunted?
- What TZ1-TZ3 built: `pg_zone_address_zones()` / `pg_zone_address_zone_ids()` / `get_tax_rate_for_address()` (`includes/fn/forms.php`), `get_valid_zones_for_destination()` and `validate_product_for_destination()` (`includes/fn/ecommerce.php`), `includes/fn/store_zones.php` (writes, the 11.0.301 notice), `includes/forms/tax_zone_form.php` (overlap warnings, No country mark), `includes/fn/tax_zone_list_edit.php`, `view_tax_zones.php`, `add_`/`edit_tax_zone.php`, the ERP readers in `includes/erp/products.php`, the Countries and States columns of `zone_form.php`.

## What did the hunt's PR fix?
- Deleting a state could widen a tax or shipping zone to the whole country without a word: a zone that lists the country and names only that state names none of it afterwards. Edit State's Delete confirmation now counts and names those zones (`ui/commerce-delete-confirm.md`).
- The store API's `states` parameter of the four zone writes said "[] covers none"; a listed country with none of its states named is covered whole. The description says so now.
- The tax zone form's pickers named countries without telling twin rows apart, while the overlap box and the lists did: now `pg_zone_form_labels()`, as the shipping zone form (`ui/tax-zone-shared-form.md`).

## What was read clean?
- The lookup's levels and oldest-first order against `commerce/zone-whole-country.md`; the shipping callers' `array_intersect()`; the ERP's `erp_account_zone_rate_source()` and `erp_zone_drawn_by_state()` against the checkout.
- The overlap warnings (`pg_tax_zone_form_levels()`, `pg_tax_zone_form_overlaps()`) against the lookup; the No country mark, pill and notice; the quick edit keeping the links.
- The 11.0.301 notice: the claim before the read, a new site told nothing, the title cut to `notifications.title` (256), the bell line's visibility and link.
- No database in the session: the new state-delete count query was read, not run.

## What was seen and left?
- Moving a state to another country on Edit State widens a zone the same way; rare, not warned.
- Two country rows of one code: the lookup reads the states of one of them only.
- `get_default_tax_rate()` (cart estimate) ignores the store's state while the ERP's store rate uses it; older than TZ2.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/zone-whole-country.md, docs/memory/ui/tax-zone-overlap-notice.md
