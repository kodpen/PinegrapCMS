---
name: update-member-post-kept
description: A signed-in member's cart, checkout or site form sent between an update's files and its database steps: kept in the session with a 503 notice, never stored; payment returns go on (PR #18391)
module: maintenance_mode
---

## What happens to a member's post in the gap?
- `pg_upgrade_member_post_gate()` (`includes/fn/maintenance_mode.php`) answers a member's POST to `shopping_cart.php`, `express_order.php`, `order_preview.php` or `custom_form.php` with a 503 notice and Retry-After. Nothing is written to the database.
- What was typed goes into the form's liveform session fields, where a refused submit keeps it, so the page shows it once when it is opened after the upgrade. The notice links to that page (a site form's `send_to`), prints nothing that was typed and holds no form.
- The session and its form token survive the upgrade: sent again, the post gives one record or one order. Reloading the notice after the upgrade sends the original post, once.
- Before, the post was sent to the installer's screen and lost, or half written.

## Why is it not stored as an anonymous visitor's is?
- New code on old tables can stop halfway: on a 2026.4.10 database the cart ended in "Query failed" after lines were written, and an order preview placed the order while the member saw the installer.

## Where is it asked?
- The three order screens call it right after `validate_token_field()`, before `initialize_order()`: quick add lines and quantities are written early, and a second submit added them twice.
- `custom_form.php` reaches it through `validate_user()` and `pg_require_current_schema()`, before it writes anything. Staff go on to the installer there; an anonymous visitor's post is stored as before.
- A new site script whose member post must be kept: its liveform name in `pg_upgrade_post_form()`, and the call before its first write.

## What is not kept?
- Card fields, payment tokens, passwords, CAPTCHA answers (`pg_upgrade_post_field_kind()`) and uploaded files. The notice says so when a card or a file had been given.
- A changed cart quantity or donation amount: the cart screens draw the line's stored figures. The notice says so when one was changed.

## What about a customer coming back from a payment service?
- Never held: the money may be taken. `express_order.php` skips the `validate_user()` of the offline payment choice for such a member, which led to the installer with the order incomplete. The receipt page then shows the page notice until the upgrade is done.

## Why is `form_fields.rules` probed in the cart scripts?
- The column comes with 2026.11.0. Read without `pg_schema_has()`, a cart holding a product with its own form stopped for everybody in the gap, a payment return included. `shopping_cart.php`, `express_order.php` and `cart_action.php` probe it.
- Left: `get_shopping_cart.php` and `get_express_order.php` still read it unprobed, so in the gap an anonymous visitor's page with such a product shows "Query failed".

## How was it verified?
- `tests/update_member_post_test.php`; sandbox with a 2026.4.10 database from its tag, today's files, then the upgrade. Not run: a real gateway's return.

Related: docs/memory/platform/updated-while-open-hunt.md, docs/memory/platform/update-replace-window.md, docs/memory/waf/form-submission-checks.md
