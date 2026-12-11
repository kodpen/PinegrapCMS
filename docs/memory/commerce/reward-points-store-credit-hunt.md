---
name: reward-points-store-credit-hunt
description: Bug hunt of reward points and store credit (2026-12-11): what the screen hunt fixed on My Account's classic template, what read clean, what was left
module: store_credit_points, store_credit_account
---

## What was fixed?
- My Account, classic built-in template (`includes/templates/my_account_system.php`), Store credit block: the "Convert to store credit" button carried `software_input_submit_tiny_secondary`, the square "x" button that the sample themes size 1.25em, so it showed as a box with one letter. It now carries `software_input_submit_small_secondary`.
- The same block's card table had no room between cells: the Amount and Balance columns read as one figure ("$999,999.99$999,999.99") and on a 390 px phone the table ran past the screen. Cells after the first now keep `padding-left: 1em`, money stays on one line, and the table scrolls inside an `overflow-x: auto` box.
- Test: `tests/store_credit_account_template_test.php`.

## What read clean?
- Conversion (`convert_reward_points.php`, `pg_credit_points_convert()`): a success notice, the refusals "do not have that many", "under the smallest conversion" and the browser's own whole-number check, seen on the sandbox; points and the new `points` card written as `store-credit-points.md` says.
- The Bootstrap stock template (`includes/templates/my_account.php`) at 1440 and 390 px; the staff Store Credit card on Edit User (every state: Open, Used, Voided with its reason, Expired, the longest reason) at 1440 and 390, light and dark; the Rewards card of Settings › Commerce at both widths and themes.
- The take-back counts, the checkout sync and box, the void and reduce writers (read, not changed).

## What was left?
- The designer my_account widget's `store_credit` section was not opened on the sandbox (no designer page with the widget in the sample site); its markup was read only.
- A site whose My Account page has a custom layout written before store credit (the sandbox's sample site has one) shows no store credit and no conversion form: by design, a custom layout prints `$store_credit` only if written to (`core/privacy-request-form.md` names the same rule).
