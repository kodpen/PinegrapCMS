---
name: settings-ecommerce-lines-to-homes
description: Site Settings › Ecommerce, the lines that lead to what the shop sets on another screen: Closed periods and Rhythm settings (Customers Report), Delivery problem settings; who sees them, where they land
module: commerce_settings_fold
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

## Where will the barcode label template stand?
- Architect (2026-12-26): in Store beside "Default barcode type", as a drawer; the product's "Edit Template" button stays; the same column and save (`save_barcode_template`), no button for who may not save it. Not built yet.
- What it takes: `editBarcodeTemplate()` (`backend.src.js`) builds its form inside its own dialog, by element ids. The form has to become one function that draws into a given box, as both can be on one page. The editor needs no product (it has sample values), only the JsBarcode file, which the product screen alone loads.

Test: `tests/settings_commerce_leads_test.php`.

Related: docs/memory/ui/settings-ecommerce.md, docs/memory/ui/settings-crossings-rule.md
