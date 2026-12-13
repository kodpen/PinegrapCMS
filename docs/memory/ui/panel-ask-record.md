---
name: panel-ask-record
description: A record screen names its record to the Ask the assistant drawer: pg_panel_ask_subject(), the chip "About: Order #1042", the tag a line carries once, what the kept talk remembers
module: panel_ask
---

## How does a screen name its record?
- `pg_panel_ask_subject($kind, $id)` (`includes/fn/panel_ask.php`), called before `pg_page_shell()`. `pg_panel_ask_button()` and the account menu's item then carry `data-pg-ask-kind` / `data-pg-ask-id`; nothing else of the screen is passed on.
- A kind that is not a record kind of `ws_record_type_keys()`, or an id of 0 (a record not yet saved, `add_product.php`), names nothing.
- The screens: the list in `panel-ask-drawer.md`; `tests/panel_ask_test.php` holds it with the kinds left out and fails on a kind in neither.

## How is the chip drawn?
- `pg_ask_drawer.js` sends the pair with `ask_assistant_open`; `pg_panel_ask_about()` resolves it with `ws_refs_resolve()` for the asker. Known and not gone: `data.about` = kind, id, tag `<#order:1042>`, text "About: Order #1042", icon. Otherwise nothing and no chip.
- The chip stands above the field: `pg-pill` (neutral), the kind's icon, the text cut with an ellipsis, a `pg-icon-button` "Remove" that takes it off until the screen is left. Under the note, while it shows: "The assistant reads what is saved, not what you are typing."

## What does a line carry?
- While the chip shows: `<assistant tag> <#order:1042> text`. The field's limit is the option's `max` less the tag and its space.
- The kept talk remembers the record named last (`subject: "order:1042"`, packed only when there is one, so the card's talk keeps its shape): a later line on the same record carries no tag and shows no chip; another record's screen shows the chip again. "New chat" forgets it and the chip is back.
- A restored line drops the tag (`talkOwnText()`), so the person sees their own words.

## Why?
- Plan `panel-ask-assistant`, PA3: the drawer knew nothing of the screen the person stands on. Only the tag leaves the screen (`plans/panel-ask-assistant-rules.md`); the assistant reads the record with the asker's rights (`workspace/workspace-ai-reading-tools.md`).

Related: docs/memory/ui/panel-ask-drawer.md, docs/memory/ui/panel-ask-top-bar.md
