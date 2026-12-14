---
name: panel-ask-record
description: A record screen names its record to the Ask the assistant drawer: pg_panel_ask_subject(), the chip "About: Order #1042", the tag a line carries once, what the kept talk remembers
module: panel_ask
---

## How does a screen name its record?
- `pg_panel_ask_subject($kind, $id)` (`includes/fn/panel_ask.php`), called before `pg_page_shell()`. `pg_panel_ask_button()` and the account menu's item then carry `data-pg-ask-kind` / `data-pg-ask-id`; nothing else of the screen is passed on.
- A kind not in `pg_panel_ask_kinds()` (kind => screen), or an id of 0 (a record not yet saved: `add_product.php` calls nothing), names nothing (`pg_panel_ask_subject_of()`).
- The screens: `view_order.php` order, `edit_product.php` product, `edit_product_group.php`, `edit_offer.php`, `view_cart_quotes.php`, `edit_contact.php`, `edit_user.php` user_account,
- Also: `edit_submitted_form.php` form, `edit_calendar_event.php`, `edit_booking.php`, `edit_erp_account.php`, `edit_erp_invoice.php` invoice, `edit_erp_waybill.php` waybill, `erp_receipt.php` receipt, `erp_inbox_document.php` edoc, `edit_erp_quote.php`, `edit_page.php` page. The card gets no chip. `tests/panel_ask_test.php` lays `ws_ref_types()` against `pg_panel_ask_kinds()` and its list of kinds left out (file, task, plan, channel, with reasons) and fails on a kind in neither.

## How is the chip drawn?
- `pg_ask_drawer.js` sends the pair with `ask_assistant_open`; `pg_panel_ask_about()` resolves it with `ws_refs_resolve()` for the asker. Known and not gone: `data.about` = kind, id, tag `<#order:1042>`, text "About: Order #1042" (the tag's label), icon. Otherwise nothing and no chip.
- The chip stands above the field: `pg-pill pg-tone-gray` with the kind's icon in place of the dot, the text cut with an ellipsis; beside it a `pg-icon-button-sm` "Remove" that takes it off until the screen is left. Under the note, while it shows: "The assistant reads what is saved, not what you are typing."
- The drawer's foot is `flex-wrap: nowrap`: Bootstrap's footer wraps, and a wrapping column took the long name's width, so a 93-character product name pushed the drawer past a 390 px screen.

## What does a line carry?
- While the chip shows: `<assistant tag> <#order:1042> text`. The field's limit is the option's `max` less the tag and its space.
- The kept talk remembers the record named last (`subject: "order:1042"`, packed only when there is one, so the card's talk keeps its shape): a later line on the same record carries no tag and shows no chip; another record's screen shows the chip again. "New chat" forgets it and the chip is back.
- A restored line drops the tag (`talkOwnText()`), so the person sees their own words.

## Why?
- Plan `panel-ask-assistant`, PA3: the drawer knew nothing of the screen the person stands on. Only the tag leaves the screen (`plans/panel-ask-assistant-rules.md`); the assistant reads the record with the asker's rights (`workspace/workspace-ai-reading-tools.md`).

Related: docs/memory/ui/panel-ask-drawer.md, docs/memory/ui/panel-ask-top-bar.md
