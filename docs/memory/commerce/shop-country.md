---
name: shop-country
description: The shop's country: Organization Country in General, taken by an empty "Merchant Country (2-letter code)" in SEO; the ERP's own (the Countries list's default) and the lines that name the difference
module: shop_country
---

## Which country is the shop's?
- Site Settings › General › "Organization Country" (`config.organization_country`), a name or a code. `pg_shop_country_code($text)` gives its two-letter code, '' for a country the software does not know.
- Architect (2026-12-25): three boxes held a country and could differ in silence; the organization's is the shop's, and what was typed elsewhere wins there and is kept.

- PR #21025. A name typed in the panel's language is known on a page in another language too: the function asks the panel's wording after the page's.

## Who reads what?
- Shipping and return markup (`pg_product_merchant_jsonld_parts()`, `includes/fn/seo.php`): `pg_merchant_country()`, the typed "Merchant Country (2-letter code)" (SEO › Structured data), else the organization's. The box stays empty and shows that code as its placeholder; a line under it says so, or that nothing is told while General names no known country. Nothing is stored for an empty box.
- So a shop with a shipping rate or a return period saved and that box empty tells Google both since this change; before, it told neither.
- Legal return period: `pg_return_shop_country()`, the organization's country, else the typed merchant country ([[shop-return-period]]). It reads the stored `MERCHANT_COUNTRY`, never `pg_merchant_country()`: a merchant country typed for Google must not change which law holds.
- The ERP, cash rounding and the checkout's first country: the Countries list's default (`pg_erp_store_country()`), on purpose their own.

## Where does a person see that two differ?
- General, under "Organization Country": one line with both values and a link to the Countries list, only when both are filled and differ ("Türkiye" and "TR" are one country). `pg_shop_country_differs_html()`.

## What does the Structured data card say of shipping?
- "Standard Shipping Rate" and the transit days go to Google, the checkout charges by the shipping methods: one line says so and leads to All Shipping Methods. The markup is not built from the methods.

Related: docs/memory/ui/settings-general.md, docs/memory/ui/settings-seo-open-rows.md, docs/memory/platform/structured-data-open-graph.md
