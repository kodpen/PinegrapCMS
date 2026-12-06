---
name: bug-hunt-areas-widgets-billing-information
description: Bug hunt of the Billing Information system widget (2026-12-06): tax number box width, a guest's tax number on a return visit, the opt-in mark; three faults fixed, what read clean
module: widgets_billing_information
---

## Which area was hunted?
- `includes/fn/widgets_billing_information.php` against its handler `billing_information.php` and the classic screen `get_billing_information.php`; the starter tree in `style_designer.src.js` (`case 'billing_information'`) was read, not changed.
- Rules checked against: `designer/billing-information-widget.md`, `core/consent-log-checkout-writer.md`, `commerce/express-order-tick-boxes.md`, `workflow/bug-hunt-areas-vat-number-checkout.md`.

## What did the hunt's PR fix?
- The tax number box kept the starter tree's maxlength 11 on a store outside Turkey, so an EU VAT id with its prefix (NL123456789B01, 14 characters) was cut and refused. `pg_bi_fit_tax_number()` now fits it with `pg_vat_tax_number_attrs_fit()`, as the classic page and the express order widget do.
- A guest who went back from the order preview found the tax number box empty (it was read only from a signed-in member's contact), and the next submit wrote the empty box over the contact's number. For a guest or staff ghosting, `pg_bi_start_values()` now takes tax number and office from the order's contact when no account holds that contact, the contact the handler writes to.
- The form posted `opt_in_displayed=true` whenever the box was offered, also when the designer had deleted it or it sat in a dropped block, so `pg_consent_log_checkout()` logged an e-mail marketing refusal nobody gave. `pg_bi_opt_in_displayed()` posts `true` only while `_eo_tree_asks_opt_in()` finds the box, '' (no answer) otherwise, `false` for a contact already opted in.
- Tests: `tests/billing_information_widget_test.php`.

## What was read clean?
- Values after a refused submit: every control, the tick boxes included, comes from the liveform, so an unticked box stays unticked (the express order fault of #5082 is not here).
- The order's value, else the member's contact; the referral source from the order's code, else the lead source; the default country; the custom billing form's stored answers only before the first submit.
- Parts the page turns off drop their controls with the block; the custom fields' `required` follows the page row; the SMS mark only while the box is drawn; the next page id and its staff warning.
- The tax-exempt box start reads `orders.vat_id` from the `SELECT *` row, so a reverse charge does not tick it.

## What was left?
- Nothing in the widget's file. The starter tree still says maxlength 11 for the tax number in `style_designer.src.js`; the render fits it, so the canvas alone shows the narrow box.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/billing-information-widget.md
