---
name: template-shop-parts
description: Plan (2026-12-22): parts the templates lacked: featured flag on a listing card, bundles in the catalog key, reference line in starters, sample ad region and queue place, two options; SP1-SP7
priority: 6
---

## What is asked?
- The feature steps of `plans/template-second-round.md` (#17419, #17513, #17512, #17519, #17521) named parts a template could not place. The templates were finished without them; nothing waits.
- Architect (2026-12-22, agent channel requests 3460 and 3492): seven steps; one part needs nothing new, one is a product feature and is no step.

## What was found, part by part?
- A "Most chosen" mark on a listing card: the listing carries `__featured` and a template's `catalog` key takes `'featured'` on a product, but a card has no flag to show an element by it. SP1.
- A bundle's contents in a template's `catalog` key: not made today. SP2.
- The reference price line on a product page: `__reference_price` and `__reference_label` are the widget's tokens (`commerce/product-reference-price-storefront.md`); the starter layouts do not place them. SP3.
- The ad widget comes with no region, so its section is empty until one is made by hand; the walk-in queue link needs a place's number no placeholder gives, and five templates left it out. SP6.
- A short listing always draws its page numbers; Recent comments counts 5, 10, 20 or 50, so a row of three is not filled. SP7.
- An icon per product on a listing card: no new part. The card binds the product's picture (`__image_url`) and the `catalog` key takes `'image'`; an icon field on a product would be a schema change and is not asked.
- A range of days on a product page (pick-up to return): a product feature, the owner's to decide; no step.

## What does every step keep?
- No schema change. A saved page, a saved layout and an opened template stay as they are; only a newly placed widget or a newly opened template gets the new part.
- Before a step, check the open PRs on its files; a step that names a PR on its line starts only after it has landed.

## Which steps are there?
- SP1 (S) The listing card's flag for a featured product, beside `catalog_item_has_image` in `widgets_catalog.php`, with its designer twin, the canvas sample and `check_bindings.php`; a test.
- SP2 (S) The `catalog` key makes a bundle: a product names its contents by SKU and quantity and its pricing, through `includes/fn/bundles.php`; found again by SKU, only what is missing is made; a test.
- SP3 (S) The product page widget's starter layouts place the reference line under the price, as the listing's cards do. Opened on a sandbox with a compare-at price and with none, 1440 and 390 px.
- SP4 (S) after SP1, SP2 and #17419: Events' featured pass gets its "Most chosen" mark back. Online Courses gets no course bundle: a bundle refuses contents that open a private folder (`commerce/product-bundles-hunt.md`), and a product that only looks like one is not made; a place drawn for it is removed.
- SP5 (M) after SP3, #17513 and #17512: Launch's product page shows the reference line; Launch's accessory cards and Ski Resort's rental cards get a picture per product.
- SP6 (M) after SP2, the same file: a template names a sample ad region with its house ads and a sample walk-in queue place. Both are made where the template's other data is made, found again by name and then left alone; the queue place is made closed. Placeholders give the ad widget its region and `queue.php?place=` its number. The closed place's page is opened on a sandbox.
- SP7 (S) Two options, unset draws as before (`designer/designer-options-new-row.md`): the catalog listing's "Pagination" off; the Recent comments count also takes 3, 4 and 6.

## Close-out
- Each step corrects its topic file in `designer/`. By the architect after the last step: this file is deleted.

Related: docs/memory/plans/template-second-round.md, docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/commerce/product-bundles-storefront.md
