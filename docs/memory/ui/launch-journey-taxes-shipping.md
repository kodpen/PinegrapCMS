---
name: launch-journey-taxes-shipping
description: The set-up step "Taxes and shipping" of a shop with no tax zone, shipping zone or method, or goods in no zone: when it is listed, how it is finished; the sample methods' sentence
module: launch_journey_site
---

## When is the step "Taxes and shipping" listed?
- Only while something is missing, right after "Payment live" (key `taxes_shipping`): a shop in a country without a region file or in India starts with no tax zone, zone or shipping method (`platform/install-region-built.md`), one in Canada with its taxes and no shipping, and nothing on the card said so before IC4 (#20037). A shop that starts with them all (every country with a region file but Canada and India) sees nothing new.
- Asked where payments are: the purpose Shop, or a site of any purpose with a product on sale; the shop switched off is the payment step's to say. A site that sells nothing never sees it.
- It is judged each time from the tables, as the other steps are: made complete it leaves the card and "N of M", and it comes back when the last tax zone or method is deleted. Nothing is stored.

## What counts as missing?
- `pg_launch_journey_taxes_shipping_missing()` (pure) gives the facts `tax_zone_missing`, `shipping_method_missing`, `zone_missing`, `zones_empty`, `products_no_zone` and `zones_no_method` (names). Those about zones, their order and what they open: `no-zone-said-early.md`.
- The first two are asked with Site Settings › Ecommerce's own queries, `pg_tax_zone_covers_sql()` and `pg_shipping_method_reaches_sql()` (`includes/fn/commerce_settings_fold.php`), so the two never disagree: a zone without a country, a method without a zone, a method past its end time and a Protected method count as none; a Protected one that is the reason is said on the step. "Rates by the buyer's country" on counts as a tax.
- Not asked: the tax zone while Tax is off or nothing on sale is taxable; the method while Shipping is off or nothing on sale is shipped (downloads, tickets). With no product on sale yet both are asked.

## How does a shop that needs neither finish it?
- For a tax zone or a method "Do it" opens Site Settings › Ecommerce, not the zone list: Store holds the Tax switch beside the link "All Tax Zones", Shipping its switch beside "All Shipping Methods" (reason `no_shipping_method`). Switching one off answers that half; "Not for this site" hides the step.
- A warning, never a blocker: "Worth a look" in the go-live check. A small seller may be exempt from tax.

## Where does the owner read that a shipping method is a sample?
- All Shipping Methods, above the list: "Samples from the installation, not your prices yet: …" names each method whose row has no user (`pg_shipping_method_sample_text()`). The region files write `user` 0; the form, quick edit, the API and Pinegrap AI write who saved, so the sentence goes after the first save, even of an unchanged method.
- Why: Germany's, Spain's and France's sample fee of 5 euros holds for the whole country, the Canary Islands included, and nothing said it was a sample. The classic sample site's methods carry the dump's user and are not named.

Tests: `tests/launch_journey_taxes_shipping_test.php`.

Related: docs/memory/ui/launch-journey-catalogue.md, docs/memory/platform/install-region-euro-countries.md, docs/memory/ui/settings-ecommerce-row-lines.md
