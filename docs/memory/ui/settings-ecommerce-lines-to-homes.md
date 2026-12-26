---
name: settings-ecommerce-lines-to-homes
description: Site Settings › Ecommerce, the lines that lead to what the shop sets on another screen (Closed periods, Rhythm and Delivery problem settings) and the barcode label template's drawer
module: commerce_settings_fold, product_label
---

## Which row leads where?
- Store, group "Order rhythm": Closed periods and Rhythm settings, both on Customers Report › Rhythm (`#pg_closed_periods`, `#pg_rhythm_settings_title`).
- Shipping, group "Delivery problems": Delivery problem settings, a drawer of the Delivery problems screen. `view_delivery_problems.php?settings=1` opens it by itself.
- Owner (2026-12-25): scattered settings are gathered. The architect decided these stay where they are kept and get one line: same stored value, same right, same save.

## Who sees a line?
- Only who may change what it leads to (`pg_customer_rhythm_may_change()`, Manager and above), while the store is on and the tables are there: both screens refuse a store that is off. Anybody else sees neither the line nor its group.

## How is such a line drawn?
- `pg_commerce_settings_lead($may, $label, $line, $links)`: the group's label, one help line, the links in the same tab.
- Pressed while the dialog stands on the very page it leads to, a link would only change the fragment under the dialog. `pg_commerce_settings_reveal_script()` then adds `from=settings` to the address, so the page loads and lands on the card. A reload does not do it: the browser puts the old scroll position back.
- Unsaved fields of the pane are not kept when a link is pressed, as with All Tax Zones and All Shipping Methods; the dialog asks first (`settings-modal-dirty-tracking.md`).

## Where is the barcode label template?
- In Store, group Products, "Edit label template" beside "Default barcode type" opens the drawer `pgset-label-template`; the Product screen's "Edit Template" stays and opens its own dialog. One template for the shop: `config.barcode_label_template`, saved by the `save_barcode_template` action. The pane's own Save does not touch it.
- `pgLabelTemplateForm(root, opts)` (`backend.src.js`) draws the form in both: chips, canvas, Reset to Default, Save Template. It looks inside `root` only (`data-pg-label-form`, `data-pg-label-reset`, `data-pg-label-save`), as the drawer and the dialog can stand on one page.
- `pg_product_label_template_may_save()` (`includes/fn/product_label.php`) is the one rule, for the button, the drawer and the action; who may not save gets neither button nor drawer.
- The JsBarcode file is read when the drawer first opens, not with the pane. In the settings the canvas shows sample values, as there is no product.
- `#settings/commerce/barcode_label_template` opens Store with the drawer open (`land()` in `pgSettingsModal`: an address that names a card's drawer opens it).
- Architect (2026-12-26): a drawer in Store, never a second dialog, and no copy of the form.

Tests: `tests/settings_commerce_leads_test.php`, `tests/settings_label_template_test.php`.

Related: docs/memory/ui/settings-ecommerce.md, docs/memory/ui/settings-crossings-rule.md
