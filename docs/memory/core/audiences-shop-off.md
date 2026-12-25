---
name: audiences-shop-off
description: Shop off: which contact group rule conditions need the shop (orders, returns, subscriptions, visits, product group interest, two consents), how the editor and the save keep a stored one
module: audiences
---

## Which conditions need the shop?
- Those marked `'shop' => true` in `pg_audience_conditions()`, by the table that feeds them:
- Orders (all, "Left a cart" and "Rhythm stage" too), "Asked for a return", "Subscription".
- Visits (all four): a visit reaches a contact only through the order it made (`visitors.order_id`), so without orders they find nobody new.
- "Interested in a product group": its topics come from catalogue pages, which draw nothing while the shop is off.
- Two answers of "Consent", Pre-information form and Distance sales contract (`pg_audience_shop_consents()`): only the checkout writes them. "KVKK consent" is also given at sign-up and stays.

## Which do not?
- "Interest score" and "Interested in a folder" come from page visits, forms, bookings and mails; Membership is a contact field; Surveys follow bookings, forms and tickets too; Contact, Consent, Forms and Contact Groups.

## What does the editor do while the shop is off?
- A new row is not offered them. A row that was opened with one keeps it in its list, marked "(shop off)", also after another condition was tried in the row. It is counted, refreshed and saved as with the shop on.
- `pg_audience_editor_data()` gives each condition and consent a `shop` flag, true only while the shop is off; `pg_audience_editor.js` filters by it.

## What does the save refuse?
- `pg_audience_shop_refused($rules, $stored)`: a rule set with more conditions of one shop key (or shop consent) than the stored rules have. "E-commerce is not enabled on this site." on Edit Contact Group, for a group with the switch off too. Changing the value or operator of a kept condition, moving it into a nested group or removing it is allowed.
- Counted by key, not by `pg_shop_choices()`, which knows one stored value while a rule set holds many.

## Where else can rules be written?
- Only the Customers Report ("Make a group"), which does not open with the shop off. The external API and MCP ask `pg_audience_save_refusals()`, as the screen does ([[api-contact-group-rules]]); the Workspace assistant writes no rules. A new writer asks the same function.

## And on a site with no booking and no service switched on?
- The rules about bookings are offered and refused the same way, but a stored one then matches nobody: `commerce/booking-group-rules.md`. Both counts go through `pg_audience_marked_added()`.

Tests: `tests/audiences_shop_off_test.php`.
Related: docs/memory/core/audiences-rules.md, docs/memory/ui/contact-group-rules.md, docs/memory/commerce/shop-off-classic-pages.md
