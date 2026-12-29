---
name: workspace-search-hunt
description: Bug hunts of the Workspace search box (Ctrl+K, palette.php; #13658, #16015): "#" direct message, Turkish i, people order, / in capitals, scope, Enter; what read clean and was left
---

## Which area was read?
- The Workspace search box: `includes/workspace/palette.php` whole, its screen side `assets/js/workspace_palette.js` (its window since: `ui/search-window.md`), the `ws_palette` action, and the external API's search (`ws_api_search()`, api_day.php) that asks it.
- Tests: `tests/workspace_palette_test.php` (new), with `workspace_board`, `workspace_text_fold`, `workspace_quick_create`, `workspace_command_help` and `workspace_channel_search`.

## What did it fix? (#13658)
- A message, decision or file found in a direct message read "#" with no name under it: a direct message's `ws_channels` row has no name. `ws_palette_where()` (pure, through `ws_record_ref_where()`) names it by the other person, else "Direct message", without the #.
- The Tasks group (and every `ws_tasks_list()` search: My Tasks, the channel board) missed "yanıt" for "YANIT": its title search was a plain `LIKE`. It now asks `ws_text_like_sql('t.title', …)` as the messages do (`workspace/workspace-text-fold.md`).
- An @ search put "Çağla", "Şule", "Ömer" after "Zeynep": the people were sorted by bytes. `ws_palette_people_order()` (pure) sorts the open channel's people first, then by name in the Turkish alphabet's order, equal names in the order they came.

## What did the second hunt fix? (#16015)
- "/INVITE", "/Invite" or "/IZIN" listed no command in the box, though the writing box runs them: `ws_palette_commands()` matched in Turkish lower case only (I → ı). It now tries the name as typed, then `ws_command_fold()`, as the writing box's list does; one line a command.
- After the channel header's search or /search, Ctrl+K and the rail's magnifier kept "Only in #channel": `open()` now sets the scope every time, `here` only when asked.
- Enter pressed after the 300 ms wait, before the answer came, opened a line of the words before: `state.waiting` holds the search on its way, and Enter does nothing until it is drawn.

## What was found after the hunts? (#17646)
- The # record kinds matched with a plain `LIKE`, so "yildiz" missed a contact named "Yıldız": every kind's names now go through `ws_ref_search_like_sql()` (`workspace-text-fold.md`).

## What did the walk over every screen fix? (#23487)
- The scope chip of a direct message read "Only in #": the row has no name. `here()` (workspace.js) says `direct`, and the chip reads "Only in this conversation" (`pal_here_direct`).

## What read clean?
- Access: every group asks the function its own screen asks; decisions and files keep a row only when `ws_can_read_channel()` passes, leave the mailbox and the rows deleted for oneself out; "Only in #channel" refuses an unreadable channel and reads its discussions.
- Second hunt: the escaping of every group's LIKE pattern (`escape_like()` in `ws_text_like_sql()`, notes, `ws_ref_search()`), locked notes, the API's search and its scopes, `ws_message_search()` with the rows deleted for oneself.
- The # record kinds and their prefixes, the API's record scopes and its Claude channel filter, the create lines, the snippet, the recent searches and the keyboard.

## What was left, and why?
- The / list of the box does not leave out an agent's command its agent may not use in the open channel (the writing box's list does); running it is refused there, so nothing wrong happens.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-text-fold.md
