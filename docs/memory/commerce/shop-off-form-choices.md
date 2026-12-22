---
name: shop-off-form-choices
description: Shop off: a form offers a new record no choice that needs the shop, a record that has one keeps it marked "(shop off)"; short links, auto dialogs, campaign profiles, experiments
module: shop_switch
---

## What does a form do with a choice that needs the shop while the shop is off?
- A new record is not offered it, and the server refuses it when it is sent anyway ("E-commerce is not enabled on this site.").
- A record that already has it keeps it: the option stays, marked "(shop off)", and the record can be renamed, changed, switched off and saved. Changing it to another shop choice is refused.
- `pg_shop_choices($options, $shop, $stored)` filters a select's options, `pg_shop_choice_refused($value, $shop, $stored)` is the save's check (both in `includes/fn/shop_switch.php`). `$stored` is read from the database row, never from the request. Both take the shop's state as a last argument for tests: another test file defines `ECOMMERCE` in the same process.

## Which forms use it?
- Create / Edit Short Link, the short links list's quick edit, the file manager's and the API's short link requests: Destination Type "Product Group" and "Product".
- Create / Edit Auto Dialog and the API's dialogs: "Visitors with a cart".
- Create / Edit Campaign Profile and the API's profiles: the order, product, subscription and store credit actions. A user without the e-commerce right is refused as before, the shop on or off.
- Experiments of a page: the goal "An order is completed"; an experiment's goal is chosen only when it is made, so nothing is kept.
- A new form with such a choice calls the same two functions.

## Why?
- #17963: Action stood empty on a profile with an order action, and as it is required the browser held the form back, so the profile could not even be switched off. #17964: a new short link or dialog could be made for a shop that is off.
- `tests/shop_off_form_choices_test.php`.

Related: docs/memory/commerce/shop-off-classic-pages.md, docs/memory/ui/email-campaign-profile-shared-form.md, docs/memory/ui/short-link-shared-form.md, docs/memory/ui/auto-dialog-shared-form.md
