---
name: workspace-flows-recipe-left-out
description: What a ready setup of Orders, Cart and quotes or Forms does not do, and why: the shop sends it itself, what a sales quote's mail may name, a yes that comes later
---

## What do the shop's own messages leave out of a recipe?
- What the shop sends by itself is no step of a recipe, to the customer or to the staff. Left out of the recipes of Orders, Cart and quotes, Forms for it: the thanks after `form.paid` (the sender's copy and the receipt go out at the payment), the applicant's e-mail after `application.decided` (the Decisions tab), "let me know" on `order.proof.changes_requested` (an e-mail to the shop) and on a sales quote's answer (the bell and an e-mail).
- `quote_thanks` writes to a sales quote's customer (`workspace-flows-quote-person.md`): the shop itself sends no thanks for a yes. It says "Hello," and `{{trigger.number}}`, as a quote fills no `{{customer}}` and `{{record_title}}` is in the staff's language.
- `form_join_list` reads the contact's opt-in as the form is sent: with double opt-in on, the yes comes later and the person is not put on the list by it.

Tests: `tests/workspace_flow_recipes_shop_test.php`.

Related: docs/memory/workspace/workspace-flows-recipe-format.md, docs/memory/workspace/workspace-flows-email-record-person.md
