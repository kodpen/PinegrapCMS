---
name: workspace-variant-set-change
description: A variant set added from a change card (variant_set, PR #1943): fields, variants and price_rules, checks, writer, events, matrix card
---

## What is it?
- `variant_set` in `ws_change_types()` (includes/workspace/changes.php): one 'select' product group and a product per row, actions `create` and `update`, right `ecommerce`, tag `product_group`, table `product_groups`. `update` adds or takes out variants and adds options (`change_variant_set.php`, commerce/variant-set-later-changes.md).
- Proposed like every kind: an application through `workspace.changes.propose` or its task twin (no route of its own), Claude in its answer's `changes`, Pinegrap AI with `propose_change` (variants and price_rules as JSON lists). The person applies it on the card.

## Which fields?
- `name`, `short_description` (the group's name when given), `full_description`, `enabled` (off sale unless true); create-only `parent_id` or `parent_name`, `price` (the base, minor units), `price_rules`, `axes`, `variants`, and the shared fields the route takes (tax rate, weight, sizes, MPN, pictures …): words, category and limits in commerce/variant-set-whole.md.
- `variants` (`ws_change_variant_rows()`, pure, limit [100 rows, 100 characters]): objects of name (SKU), short_description, gtin, barcode, images, compare_at_price, attributes ({attribute, option} by word or {attribute_id, option_id}, one per attribute), price (whole minor units, `pg_catalog_variant_set_minor_units()`; left out: priced by the rules), quantity (0..1000000, tracks the stock). A SKU twice, an unknown field: refused. Refusals name `variants[i].field`.
- `price_rules` (`ws_change_price_rules()`, pure): the list POST /product-groups/variant-sets takes; amounts whole ints, kept as its `attributes`.

## What is checked?
- `ws_change_create_check()`: name and variants. `ws_change_variant_set_refusal()` from `ws_change_check()` (proposal and apply): group name unused, `pg_variant_whole_plan()` and `pg_variant_whole_row_problem()` (SKUs, barcodes, pictures), a row without a price needs rules, then `pg_catalog_variant_set_check()` on `ws_change_variant_set_data()`.

## How is it written?
- `ws_change_write_variant_set()`: `pg_variant_whole_write()` with the applier (attributes, options, category and set in one transaction), `submit_form` empty, `barcode_auto` false; the starting row of a Workspace product (`ws_change_variant_set_data()`); no parent: `pg_catalog_group_top_id()`.
- Then `pg_audit_record()` per product, `pg_catalog_seo_rescore()` per product and the group, `product.created` per product and `product_group.created` once. Decision tag `<#product_group:id>`.

## How is it shown?
- Card: the variants field carries `matrix` (`ws_change_variant_set_matrix()`, labels from `ws_change_variant_set_labels()`): one column per attribute in the rows' order, the SKU, the row's stock, its own barcode, pictures and compare-at price when any row has one, the price each row gets (`pg_catalog_variant_set_price()`, shown with `ws_money_out()`), a pencil on a typed price.
- workspace.js draws the table (`field.matrix`) folded under Compare beside the number of variants. "New with this set" names what is made beside the products.
- Decision and API `to_shown`: the SKUs; the rules as how many attributes set the prices.
- Pinegrap AI's guide lists the shop's attributes and options with ids (`ws_ai_variant_attributes_guide()`, 20 × 40) and says a new one is named by its word: it reads attributes nowhere else. Applications read them with GET /product-attributes.

## What is left out on purpose?
- Not a scheduled action's change or rule record (`ws_scheduled_change_skipped()`, `ws_scheduled_record_types()`). Not a record kind: an exception in `workspace_record_kinds_registry_test_lists()`.
- No product form or choice of zones: a set gets every zone (`commerce/product-shipping-zones-default.md`).

## What guards it?
- tests/workspace_variant_set_change_test.php; tests/catalog_group_writer_test.php (its announcement counted apart).
