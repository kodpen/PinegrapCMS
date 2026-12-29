---
name: checkout-widget-stored-settings
description: What the settings panel of the Shipping Address, Billing Information, Order Preview and Order Form widgets shows for a choice the widget does not hold: the open page's own row (#23544)
---

## Which value does the panel show for a choice nobody made in it?
- The one in the open page's own row, which the site goes on following (the widget writes only keys it holds). `list_all_pages` gives it per page as `stored` => (widget kind => settings, `_sc_checkout_row_settings()` in `includes/panel/shared_component.php`); the panel overlays the widget's settings on it (`_swStoredCfg()`).
- A page converted from a classic type to a widget carries no keys, so this is what its owner sees first.
- Next page and Product group are not in it: their empty choice reads "The page's own setting".

## What was the symptom?
- The panel said "None", "No e-mail", or drew a switch off, while the terms box was asked for, the receipt was sent or offline payment was offered. "None" already looked chosen, so choosing it changed nothing and the setting could not be taken away there.

## What about a receipt sent as plain text?
- No page of the list stands for it, so Order Preview shows "A plain text e-mail" while the row says so and the widget has no key. Choosing "No e-mail" or a page ends it; it cannot be chosen again in the panel.

## What does the Express Order widget do?
- Its offline switch alone reads the row (`offline_always`, `commerce/offline-payment-offered.md`); its other settings are always written, an empty one too.

Tests: `tests/checkout_widget_stored_settings_test.php`. Related: [[order-preview-widget]], [[shipping-address-widget]], [[layout-type-converter-checkout-steps]]
