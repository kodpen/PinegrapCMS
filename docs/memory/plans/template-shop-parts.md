---
name: template-shop-parts
description: Plan (2026-12-22): shop parts the templates lacked: a featured flag on a listing card, bundles in the catalog key, the reference line in product page starters; steps SP1-SP5
priority: 6
---

## What is asked?
- The feature steps TF2, TF3 and TF12 of `plans/template-second-round.md` (#17419, #17513, #17512) named five parts a template could not place. The templates were finished without them; nothing waits.
- Architect (2026-12-22): three become steps, one needs no new part, one is a product feature and is no step.

## What was found, part by part?
- A "Most chosen" mark on a listing card: the listing carries `__featured` ('1' or '0', the product's mark in its group) and a template's `catalog` key already takes `'featured'` on a product (`_pg_tpl_catalog()`), but a card has no flag to show an element by it. Step SP1.
- A bundle's contents in a template's `catalog` key: not made today. Step SP2.
- The reference price line on a product page: `__reference_price` and `__reference_label` are tokens of the product page widget (`commerce/product-reference-price-storefront.md`); the starter layouts do not place them, so a page kept on the editor's own layout prints none. Step SP3.
- An icon per product on a listing card: no new part. The card binds the product's picture (`__image_url`) and the `catalog` key takes `'image'` on a product; a template that wants a mark per product ships a picture per product. A second picture or an icon field on a product would be a schema change and is not asked.
- A range of days on a product page (pick-up to return): a product feature (a price by day, free days), the owner's to decide; no step. Car Rental keeps its booking request.

## What does every step keep?
- No schema change. A saved page, a saved layout and an opened template stay as they are; only a newly placed widget or a newly opened template gets the new part.
- Before a step, check the open PRs on its files; SP4 and SP5 start only after the PR named on their line has landed.

## Which steps are there?
- SP1 (S) The listing card's flag for a featured product, beside `catalog_item_has_image` in `widgets_catalog.php`, with its designer twin, the canvas sample and `check_bindings.php`; a test. Corrects `designer/widget-lists-product.md`.
- SP2 (S) The `catalog` key makes a bundle: a product names its contents by SKU and quantity and its pricing, through the functions of `includes/fn/bundles.php`; found again by SKU, only what is missing is made; a test. Corrects `designer/design-templates-catalog-and-look.md`.
- SP3 (S) The product page widget's starter layouts place the reference line under the price, as the listing's cards do; the element collapses when there is none. Opened on a sandbox with a compare-at price and with none, 1440 and 390 px.
- SP4 (M) after SP1, SP2 and #17419: Events' featured pass gets its "Most chosen" mark back; Online Courses gets its course bundle. Template versions go up; their tests and files in `designer/` follow.
- SP5 (M) after SP3, #17513 and #17512: Launch's product page shows the reference line; Launch's accessory cards and Ski Resort's rental cards get a picture per product in place of the one shared icon.

## Close-out
- By the architect after SP5: the lasting lines are in the files the steps corrected; this file is deleted.

Related: docs/memory/plans/template-second-round.md, docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/commerce/product-bundles-storefront.md
