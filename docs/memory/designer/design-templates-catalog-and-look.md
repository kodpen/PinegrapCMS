---
name: design-templates-catalog-and-look
description: A design template's own data and looks: catalog and contact groups made on opening, their placeholders, suggested look and palette, highlights, gallery drawing, dark sections, ratio classes.
---

## What data does a template bring?
- `'catalog'`: product groups and products (`_pg_tpl_catalog()`), made when the template opens, where its shop pages open too: the shop is on, or Publish switches it on ([[design-template-feature-requirements]]).
- A group is found again by its name (`title`, in the opening language) under its parent, a product by its SKU; only what is missing is made.
- A group in the Recycle Bin is not taken: a new one is made and the editor's message says so ([[product-group-open-parent]]).
- Pictures ship in `includes/design_templates/<id>/` and are copied to a folder of their own. Prices per currency in major units (`'USD' => 89, 'TRY' => 3499`); a new product ships to every shipping zone, unless it says `'shippable' => false` (a ticket: not shippable, no zone, no shipping step; Events template, step 3a of its plan).
- A product may grant access once its order is paid (`_pg_tpl_product_access()`): `'private_folder' => '<folder key>'` of the template's `folders` (`'private_days'`, 0 = no end), `'membership_days'` (renews the membership). The folders are made before the catalog for it; a folder may have `'access' => 'membership'` (Online Courses template).
- A product with `'gift_card' => array('subject' => …, 'body' => …)` is a gift card product (`_pg_tpl_gift_card_columns()`): Gift Card on, the plain-text e-mail with `^^code^^`, not shipped, not taxed; the e-mail writes the currency sign as a character, not the setting's entity (Salon 1.3.0).
- A product with `'recurring' => array('period' => 'Monthly', 'payments' => 0)` is a subscription (`_pg_tpl_recurring_columns()`): Recurring on, the period one of `get_payment_period_options()` (an unknown one makes no subscription), `payments` the charges in all (0: until cancelled), first charge on the order day, not shipped (Magazine, News Portal and Gym).
- A product with `'bundle'` is a bundle of others: [[design-template-bundles]].
- `'fees'` in the catalog: hidden fee products a form's `payment` setting names (key => `sku`, `title`, `description`, `price`), found again by SKU or made in no group, not shipped, not taxed (`_pg_tpl_fee_product()`): [[design-template-form-fees]].
- `'contact_groups'`: one of that name is used, otherwise made (`_pg_tpl_contact_groups()`). `'ad_regions'`, `'queue_places'`: [[design-template-ads-and-queue]].
- Placeholders: `{{product_group:<key>}}` (id; `root` = the site's top group, 0 without the shop), `{{product_group_path:<key>}}` (its address on a catalog page), `{{product_group_image:<key>}}` (its picture, a sample photo when none), `{{contact_group:<key>}}`, `{{product:<key>}}` (a fee product's id, 0 without the shop). A value that is only the placeholder becomes a number.

## How does a template suggest a look?
- `'look'` / `'palette'`: the suggested theme (`pg_design_template_theme()` keeps only keys this installation has); `'palettes'` / `'looks'` beside them, whose first entry wins: [[design-template-suggested-theme]]. `'highlights'`: the points on the installer's card.
- `'thumb'`: the gallery drawing, e.g. `'store'` → `_pg_design_thumb_store()`; without one the generic drawing. `pg_design_thumb_svg($look, $palette, $class, $label, $kind)` (`includes/fn/design_themes.php`) finds `_pg_design_thumb_<kind>()`. A new drawing uses the same CSS variables (`--tp`, `--ts`, `--tr`, `--tbr`, …): the template window changes only the variables when the palette changes.

## Which Bootstrap traps do templates hit?
- A dark section needs `data-bs-theme="dark"` together with `bg-body text-body`: the theme variables change, but `color` is inherited from the body.
- Bootstrap has no `ratio-3x4`: only `ratio-1x1`, `ratio-4x3`, `ratio-16x9`, `ratio-21x9`.
