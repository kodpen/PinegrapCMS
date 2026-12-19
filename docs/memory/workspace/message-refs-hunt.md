---
name: message-refs-hunt
description: The first bug hunt of the message tag <#message:N> (message_refs.php): what was fixed, what read clean, what was left open
---

## What was fixed?
- A poll's result line (`ws_poll_close()` in interact.php) put the question through `ws_plain_line()` with the asker's right and posted it for the whole channel: a question holding `<#message:N>` of a private channel showed every reader that message's sender, channel and first words. It now reads the tag as `Message #N` (`ws_message_refs_as_numbers()`).
- `workspace.flow.mentioned` (`ws_flow_mention_after_send()`) carried the writer's view of a message tag on to the flow; now the number alone, as the webhooks since PR #14449, and every other `#` tag as its kind's word (`tags-neutral-in-shared-texts.md`).
- The `#` list's Message kind offered system lines ("… joined the channel") among the latest ten and the number hits, though Copy as reference is not offered on them. `ws_message_ref_search_rows()` leaves kind `system` out; the latest and number queries skip it in SQL, so ten real messages still come.
- `ws_message_ref_cut()` counted code points: a flag or a family emoji at the 140th letter was cut in half on the card and in the plain words. It counts grapheme clusters (`\X`) now.
- Tests: `tests/workspace_message_ref_hunt_test.php`.

## What read clean?
- Rights: a channel left, removed from, never joined, or deleted reads hidden; a message deleted, or deleted by the reader for themselves, reads gone only to a reader of its channel; the popup takes the same right first. No sender, channel or words reach a hidden tag.
- Nested tags: a message tag inside referenced words is its number only; other tags resolve for the same reader. One query per kind, however many tags; repeated and unknown numbers are once each.
- `ws_message_refs_as_numbers()` uses the same `{1,10}` digit pattern as `ws_tokens()`, so no tag form escapes it.
- Search: the box's channel right before any read; the prefix SQL takes digits only; words go through `ws_message_search()` (two letters at least, its own escaping); every row behind the tag's right.
- Turkish letters (precomposed) count once each; every user text is `lang()`; the JS strings list holds every `mr_` key the scripts read.

## What was left open?
- `/remind` typed as a reply fills the plan's title with `ws_plain_line()` of the answered message (commands.php, `ws_command_remind_fill()`): a personal plan, so not changed.
- A scheduled message's `name` (`scheduled_messages.php`) is the writer's plain excerpt; who else reads that list was not checked.
- An edited message's card shows its new words; nothing says it was edited.
