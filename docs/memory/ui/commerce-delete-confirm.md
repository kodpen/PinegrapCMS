---
name: commerce-delete-confirm
description: Edit State, Country, Shipping Method, Zone and Product Attribute name and count, in their Delete confirmation, the records the delete removes or unlinks
---

## What does each Delete confirmation name?
- Edit State: the verified shipping addresses of the state (deleted with it, rows of `view_verified_shipping_addresses.php`), then the shipping and tax zones it leaves (#4078); a state delete keeps every country, so it leaves no zone without one.
- Edit State then names the zones it widens: a zone that lists the country and names this state and no other of it covers the whole country once the state is gone (`pg_zone_form_state_widened_counts()`, `commerce/zone-whole-country.md`); added by the tax zones hunt (2026-12).
- Edit Country: its fixed sentence (states and addresses), then the same zone sentences for the country and its states (#4078).
- Zone sentences: `pg_zone_form_member_delete_counts('state'|'country', $id)` and `pg_zone_form_member_delete_sentences()` in `zone_form.php`.
- The delete removes the `zones_*_xref` and `tax_zones_*_xref` rows; a zone that loses its last country matches no address, whatever states it keeps, as checkout and tax match states only inside the zone's countries: its methods are never offered, a tax zone charges no tax. Counted "no state or country left" before the shipping screens hunt (#12937), which missed a zone keeping states. Zones are not deleted or refused: the confirmation only says so.
- Edit Shipping Method: its ship date adjustments (deleted) and the offer actions that discount shipping on it (unlinked, so they stop discounting); a second sentence counts the arrival dates' shipping cut-offs for it (`shipping_cutoffs`, deleted with it).
- Edit Zone: the products and shipping methods losing the zone, then a second sentence for the shippable products and methods left with no other zone. Checkout intersects the allowed zones of the cart's products and offers a method only through its zones, so those can no longer ship.
- Edit Product Attribute: the products and product groups using it (the attribute and its options are removed from them).
- With every count 0 the old 'WARNING: This {var:1} will be permanently deleted.' stays. What a delete removes did not change.

## Which Turkish words do they use?
- The screens' own names: "nakliye yöntemi" (not "teslimat yöntemi"), "eyalet/il", offer action "teklif hareketi" (not "kampanya eylemi"); every warning starts "UYARI:", the plain sentences too. "Shipping Methods" is "Nakliye Yöntemleri" (panel search, the site's method template), the code help and "Shipping Method is required." say "Nakliye Yöntemi" (#4112).

## Where is it built?
- In the shared form files: `pg_*_form_delete_counts($id)` (db_q, a list of counts) and the pure `pg_*_form_delete_confirm(...counts)`, which returns a list of `lang()` argument arrays, one whole sentence each, with `{var:N}`/`{suffix:N}` (the verb "will" never agrees with a count, so no two-key pair is needed). The screen prints `h(implode(' ', array_map('lang', …)))` into `data-confirm-content`.
- Tests: `tests/commerce_delete_confirm_test.php` (keys per count combination, the screens' calls, the Turkish values).

Related: docs/memory/ui/panel-count-text.md, docs/memory/ui/state-shared-form.md, docs/memory/ui/zone-shared-form.md, docs/memory/ui/product-attribute-shared-form.md, docs/memory/ui/shipping-method-shared-form.md
