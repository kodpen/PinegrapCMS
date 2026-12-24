---
name: product-off-sale-goes-on
description: Switching a product off says where it goes on: the bundles on sale that hold it and the subscriptions that go on renewing it, with links; where it is said and by which reader
module: product_off_sale
---

## What happens to a product's bundles and subscriptions when it is switched off?
- Nothing changes in what is sold: a bundle on sale keeps selling it, a running subscription goes on renewing it. A part sold only inside a bundle is switched off on purpose, and an old plan may go on for those who have it.
- The switch says it at once: "Still sold in the bundle Tea set. 3 subscriptions go on renewing it.", each with a link. There is no switch that takes the bundles off sale with it.
- Before, no screen said so, and a faulty batch taken off sale went on being sent (#19101, PR #19605).

## Where is it said?
- Panel: Edit Product's save, the products list's quick switch, Change Selected (`edit_products.php`), the Catalog Manager's own switch and its bulk edit. The notice stays until it is closed.
- Workspace: a change card, one product's or a bulk one, says it before it is approved; the decision, the quick edit's answer and the assistant's card say it after.
- The product import: one sentence for the whole file, bundles counted and never named, with the link to the view of them.
- Site API and MCP: `POST`/`PATCH /products/{id}` answer with `warnings`, a list of plain sentences, empty when there is nothing to say; a dry run too.
- Only for products that were on sale before and are not after: a later save of a product already off says nothing. A door reads the products on sale before its write (`pg_products_on_sale_among()`) and tells about those that left.
- A save of Edit Product that would land where no panel notice is drawn stays on the screen, as it does for a kept stock count.

## Who reads the facts and who writes the sentence?
- `pg_product_off_sale_facts()` (`includes/fn/product_off_sale.php`) reads them for any number of products in two queries; `pg_product_off_sale_sentence()` builds the sentence from them (HTML with links, or plain text) and is pure.
- `pg_product_off_sale_pieces()` gives it as words and links in turn: the Workspace's cards draw them (`includes/workspace/product_off_sale_line.php`), never markup. A decision names a bundle by its tag.
- An applied card says it while the product stays off sale; a bulk one from its snapshot (`off_sale`).
- The API notes the sentence with `api_answer_warnings()` before `api_dry_run_stop()`; `api_send()` adds it to the answer.
- Pinegrap AI's two proposal tools answer it as `still_sold`; a proposal over the API and Claude's answer, rehearsed or not, in `warnings`.
- The Catalog Manager's switch and bulk edit answer with the plain text in `message` and the same with links in `message_html`, which the notice shows until it is closed.
- A bundle that is off sale or in the Recycle Bin is not named. Up to three bundles are named; more are counted, with a link to the products list's view "Bundles With a Product Off Sale" (`off_sale_part_bundles`).
- The products list draws its messages after `pg_page_shell()` has begun: before it a warning prints as site markup, unreadable in the dark theme.
- Subscriptions: active and past due, the ones the renewal charges; a paused one is not counted. The count and the list it links to (`view_subscriptions.php?renews=<product ids>`) read one condition, `pg_subscription_operator_where()`.

## What was left?
- A product switched off with its group (`update_product_group_status()`) is not told: the group's switch counts the items alone.
- Nor by the Recycle Bin, a scheduled change, an Undo that switches a product off again, the sales watch's price shield or a supplier feed.
- A recurring payment kept by the payment service itself, without a row in `subscriptions`, is not counted.

Tests: `tests/product_off_sale_goes_on_test.php`, `tests/api_answer_warnings_test.php`.

Related: docs/memory/commerce/product-off-sale-hunt.md, docs/memory/commerce/product-bundles.md, docs/memory/commerce/subscriptions-operator-screen.md
