---
name: panel-ask-assistant-pa3
description: Plan panel-ask-assistant, step PA3 in detail: a record screen names its record, the chip "About: Order 1042" above the field, the tag the line carries, which screens name which kind
priority: 6
---

## What is built?
- A screen that shows one record says so: `pg_panel_ask_subject($kind, $id)` in `includes/fn/panel_ask.php`, called before the header is printed. `output_header()` puts the pair on the button (`data-pg-ask-kind`, `data-pg-ask-id`); nothing else of the screen is passed on.
- `$kind` is a key of `ws_ref_types()` whose entry is a record; any other kind, or an id of 0 (a new record not yet saved), names nothing.

## Which screens name which kind?
- Each record kind's own panel screen, the one its tag opens (`ws_refs_resolve()` in `includes/workspace/refs.php` builds the addresses): `view_order.php` order, `edit_product.php` product, `edit_product_group.php` product_group, `edit_offer.php` offer, `view_cart_quotes.php` cart_quote, `edit_contact.php` contact, `edit_user.php` user_account, `edit_submitted_form.php` form, `edit_calendar_event.php` calendar_event, `edit_booking.php` booking.
- The ERP's: `edit_erp_account.php` erp_account, `edit_erp_invoice.php` invoice, `edit_erp_waybill.php` waybill, `erp_receipt.php` receipt, `erp_inbox_document.php` edoc, `edit_erp_quote.php` erp_quote.
- A page: `edit_page.php` names `page` (its tag opens the page on the site; the panel's screen for it is this one).
- Left out: `file` (no screen of its own in the panel), and the Workspace's own kinds task, plan and channel (asked in the Workspace).

## How is the chip drawn?
- The action `ask_assistant_open` (PA2) takes the pair and resolves it with `ws_refs_resolve()` for the asker: resolved, the answer carries the label; not resolved (no right, deleted), it carries nothing and no chip is drawn.
- Above the field, one chip from the look's pill (`pg-pill`, neutral tone) with the kind's icon: "About: Order 1042", cut with an ellipsis at the drawer's width, and a small close button with the label "Remove" that takes it off for this screen.
- While the chip shows, one quiet line under the field's note: "The assistant reads what is saved, not what you are typing."

## What does the line carry?
- A line sent while the chip shows carries the record's tag once, after the assistant's tag and before the person's words: `<assistant tag> <#order:1042> text`. The text limit (`pg_dashboard_v2_ai_chat_max()`) is lessened by the tag's length.
- The kept talk remembers the last record named (`kind:id`, beside the ids; no label, no text): the next lines on the same record carry no tag again and show no chip. On another record's screen the chip shows again.
- "New chat" forgets it, so the chip is back.

## What must not be skipped?
- `panel-ask-assistant-rules.md`, "What leaves the screen?": only the tag. A test fails if the action or the script reads a field of the screen.
- A record the person may not open draws no chip and sends no tag: tested with a person without the store's right on `view_order.php`.
- A screen opened for a new record (no id yet) names nothing.
- Every record kind of `ws_ref_types()` is either named by a screen or in the list of kinds left out with its reason: `tests/panel_ask_test.php` holds that list and fails when a new kind is in neither.
- The dashboard's card is not given a chip; its tests pass untouched.
- `ui/panel-ask-drawer.md` gains the list of screens and the rule of the tag.

## Screen check?
- At 1440 and 390 px, light and dark: View Order with the chip; the chip removed; a long name cut (a product with a 90 character name); the second line of a talk on the same order with no chip; Edit Product opened for a new product with no chip.

## Done when?
- Every state above is in "Screen check"; `tests/panel_ask_test.php` and `tests/dashboard_v2_ai_test.php` pass; a question asked from View Order on the sandbox is answered about that order, the answer's first line quoted in the PR body, or the PR body says why no model could be reached there.
