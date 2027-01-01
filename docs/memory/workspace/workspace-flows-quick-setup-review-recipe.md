---
name: workspace-flows-quick-setup-review-recipe
description: The recipes "Thank for the order" and "Ask for a review" (#20579): asked seven days after delivery; an older flow that counts from the order; when the e-mail is not sent
module: messages_automatic
---

## Why are there two recipes?
- Architect (2026-12-25, #20579): "Ask for a review" starts on `order.delivered`; a shop that started the old recipe keeps it and its card says what it does; the new card says that it waits for the order to be marked delivered.
- Before, one recipe "Thank, then ask for a review" started on `order.created` and asked "How was your order?" seven days later, also of an order unpaid or not delivered.
- `thank_order`: one e-mail on `order.created`. `ask_review`: `order.delivered`, wait 7 days, a marketing e-mail. Both in `flow_recipes/orders.php`.

## What of a shop that started the old one?
- A made flow is tied to no recipe, so nothing of it changes: it runs, is paused and started again in its row on Communication › Automatic sends. No card offers the old recipe any more.
- Its row says under the name that it writes again so many days after the order, delivered or not (`ws_flow_quick_after_order_days()`, read from the boxes: `order.created` → e-mail to the record's person → Wait for days → marketing e-mail to them).
- A card names the live flow that already writes to the customer at that moment, before a second one is started (`ws_flow_quick_overlaps()`). A paused flow is not named: it sends nothing. The recipes of the automatic e-mails are noted beside a live flow on the same start, and the two review recipes beside each other (#24108). `win_back` is noted beside a live flow that starts when a customer stops ordering (#22814).

## Which delivered orders get no review e-mail?
- `ws_flow_mail_delivery_refusal()` is asked as a marketing e-mail to the record's person goes out in a run that `order.delivered` started, in any flow: nothing is sent once the order is cancelled, all of it was returned and refunded, or it is no longer marked delivered.
- One e-mail an order for each box: several addresses, or a delivery taken back and entered again, announce more than once. A run gives way to a later open run of its flow about the same order, and writes nothing where another run's box has sent. Runs are kept 30 days, so that is how far it looks back.
- Why there and not as boxes of the recipe: a recipe holds steps alone, and flows drawn by hand need the same.
- An informational e-mail, an SMS and a WhatsApp box are not asked.

## What is never asked?
- An order nobody marks delivered: a download, a ticket, a service. The card says so. A marketplace's buyer: `workspace-flows-email-record-person.md`.
- No rule keeps this e-mail apart from the review request campaign (`commerce/product-review-request-email.md`) or the satisfaction survey: a shop that runs two of them asks twice.

Tests: `tests/workspace_flow_quick_review_test.php`, `tests/workspace_flow_mail_delivery_test.php`.

Related: docs/memory/workspace/workspace-flows-quick-setup.md, docs/memory/commerce/product-review-request-left-out.md
