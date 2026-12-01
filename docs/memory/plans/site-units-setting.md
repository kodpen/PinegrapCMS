---
name: site-units-setting
description: Plan (owner 2026-12-01): a site-wide choice of units, kilograms and centimetres or pounds and inches, for the boxes that take a weight or a size; one config column; steps UN1, UN2
priority: 6
---

## What is asked?
- The product screen's weight and size boxes open in pounds and inches every time; kilograms and centimetres need the "Convert to metric system" switch turned on for each product, and the choice is not remembered (`commerce/product-screen-units-and-commission.md`).
- Owner (2026-12-01, agent channel poll 14): "Evet, site ayarı olsun". Decision: `workflow/decisions-made-schema-60.md`.

## Which rule holds after it?
- One choice for the site, "Units", in Site Settings › E-Commerce beside the shipping switches: "Kilograms and centimetres" or "Pounds and inches". Every panel box that takes or shows a product's or a container's weight or size uses it.
- The columns keep pounds and inches (`decimal(12,4)`); the figures are converted when shown and when saved, rounded to four places as today.
- A new site starts on kilograms and centimetres; a site that exists keeps pounds and inches until its administrator changes the choice.

## What does not change?
- The API, import and export, the carriers' requests and the site's templates keep pounds and inches. The stored figures of running sites.

## Which steps?
- UN1 (M) the column, the choice in Site Settings and the product screen following it. After PN1 of `product-name-field.md` has landed (both change `product_builder.php`). Opened on a sandbox.
- UN2 (S) the shipping containers' form and list follow the choice. After UN1. Opened on a sandbox.

## UN1: what does it do?
- Schema, in the open version's migration with the idempotent helper (`release/`): `config.ecommerce_metric_units`, `tinyint(1) unsigned NOT NULL DEFAULT 0`. The installer writes 1 for a new site. The PR body names the `[SCHEME]` item. The step is rerun twice on a dev database.
- One reader, `pg_site_metric_units()`, in the module that holds the product screen's decimal helpers; false while the column is missing.
- Site Settings (`includes/settings/commerce.php`, `commerce.save.php`, `prep.php`): the choice as two radio rows in the shipping fold, with the line "Figures are stored in pounds and inches; this changes what the panel shows and takes."; found by the settings search under "units", "kg", "birim".
- The product screen: the "Convert to metric system" switch leaves. The unit beside each box is the site's, an edited product's figures are shown in it, and `pg_pb_common_from_post()` converts by the setting, never by a posted flag. The browser script's conversion (`pgProductFigure()`, `pgProductRound()`) leaves with the switch if nothing else calls it.
- Tests (red first): the reader; the conversion both ways at four places with `0,125` and `0.125`; a round trip that returns the typed figure; a posted `convert_to_metric_system` ignored.
- Sandbox: both choices; a product typed in kilograms, saved, reopened; the same product after the choice is switched; 1,440 and 390 px, light and dark.
- Memory: `commerce/product-screen-units-and-commission.md` rewritten for the setting; a file under `release/` if the folder's rules ask for one.

## UN2: what does it do?
- `includes/forms/container_form.php` and `includes/fn/container_list_edit.php`: the unit labels, the shown and the saved figures follow `pg_site_metric_units()` with the same helpers; tests for the conversion; the screens opened on a sandbox in both choices.

## Close-out
- The architect deletes this file once UN2 has landed.

Related: docs/memory/workflow/decisions-made-schema-60.md, docs/memory/commerce/product-screen-units-and-commission.md
