---
name: my-account-subscriptions-placed
description: A My Account page that names the subscriptions nowhere shows them under the orders to a person who has one, the classic page in every layout too; order with bought access and store credit, the saved page is not written
module: widgets_account, my_account_orders
---

## Does a subscriber find their subscription whatever the design?
- Yes (#24172). A My Account that names the subscriptions nowhere shows "My Subscriptions" under the orders while it is drawn. The saved tree is not written; somebody without a subscription sees nothing; one with only an ended one sees it, as in the templates' section.
- Before, only ten design templates placed the section: on Online Store, Boutique, Bookshop, Hello and the classic page a subscriber could not pause, change or cancel.
- Architect (2027-01-01): as the store credit (#20996); the way to cancel cannot depend on the shop editing its page.

## When does a page name them itself?
- With the section binding `subscriptions`, or the list `account.subscriptions` (`pg_acct_names_subscriptions()`). A heading, a link or a `has_subscriptions` condition alone is no place.
- All shipped designs either name them or take them: `tests/my_account_placed_sections_test.php` reads every one, so a new design is checked too.

## Where do they stand?
- `pg_acct_unplaced_html()` joins what the tree has no place for, in this order: subscriptions, bought access, store credit. `pg_acct_place_bought_access()` puts it in once, after the orders. A new part of this kind joins that function.
- Orders inside a box shown only with orders (`eo_visible_if`, `show_if`) or a list: the block goes after the box, or it would hide with it.
- A page header's greeting gets nothing. Nor does a tree without orders that lacks a profile or password link, or a submissions list: nothing tells it from a greeting.
- The drawing is the section's own (`pg_acct_subscriptions_view()`, `pg_subscription_customer_view_html()`), with the sentence of a cut list above it; the forms come back to the page they stand on.

## What does the classic page do?
- `get_my_account()` gives each layout `$subscriptions_html`: after "Purchased Access" in both shipped layouts; under a site's own layout file, the starter content's too, unless its text names the variable (`pg_my_account_subscriptions_under()`, as `my-account-cancelled-orders.md`). Never in a page drawn as an e-mail.
- `pg_my_account_subscriptions_style()` carries the few Bootstrap 5 rules the section needs: on an older Bootstrap the name ran into the amount.
- The layout converter makes the block the widget's `subscriptions` section.

Related: docs/memory/commerce/subscriptions-account.md, docs/memory/designer/account-subscription-credit-open-blocks.md, docs/memory/commerce/bought-access-shown.md
