---
name: assistant-use-hunt
description: Bug hunt of "Use by person" in Site Settings › Assistants and agents (2026-12-19): what was read, the four faults fixed, what was found sound, what was left for others
---

## What was read?
- `includes/workspace/assistant_use.php` (every function) and its action `includes/panel/assistant_use.php`; for reading, the pane's draw and save (`includes/settings/workspace_assistants*.php`), the dispatch row and `ws_talk_site_cap()` / `ws_talk_limit_view()`.

## Which faults were fixed?
- Share: the figure was drawn as "%12" by a hard-coded sign, so an English screen read the Turkish order. Now `lang('{var:1}%')` handed to the script as `strings.percent`.
- A switch's answer carries the table of the period it was sent with. Turned, then the period changed before the answer came: the older period's figures were drawn under the new period's button. Now an answer of another period is not drawn; the period's own read draws it.
- A switch whose request failed on the network went back with no word; now it says "The change was not saved, so the switch was turned back. Try again." (a refused answer without a message too; #16866 replaced the read's wording it first used). After a saved switch the table is drawn again and the focus is put back on that person's visible switch.
- "Largest context a person may set": every `,` `.` `_` and space was stripped, so "1000.5" was saved as 10,005 and "50,00" as 5,000 tokens. Now a separator stands only between groups of three digits (no-break spaces too); anything else is refused with the field's message.
- Tests: `tests/workspace_assistant_use_hunt_test.php`.

## What was found sound?
- Who: the action checks the token, then Administrators only (`ws_assistant_use_may()`); the card is drawn and the cap saved (`$ws_admin`) for role 0 only. A switch for an id outside the team (gone, unknown, 0) is refused; an Administrator may switch themself off (`core/assistant-right.md`).
- Periods: "This month" by `mktime()` in the site's zone (`init.php` sets it), so its first midnight holds over DST; 7 and 30 days are rolling. An unknown period is 30 days.
- Figures: the six statuses are the column's whole ENUM; tokens are NOT NULL; the job and cached columns are asked first. Shares: all 0 with no token (no division), largest remainders sum to 100, ties by order.
- Table: names and pictures by `textContent` and `src`, never markup; a deleted account is "Former member" from `ws_people()`.
- Cap: the key the talk reads (`ws_talk_site_cap()`), written only when it changed; the floor 1,000 is the talk's too.

## What was left for others?
- `ws_talk_limit_parse()` ("/autocompact", `assistant_talk_told.php`, another hunt's file) still strips every separator, so "/autocompact 1000.5" is 10,005 tokens.
- "Total · N people" counts every member drawn, those with no request included; the memory names it so, left as is.
