---
name: workspace-private-channel-names
description: "Who reads the name of a private channel in a kept sentence: those who may open that channel, a person or an application (ws_channel_told(), ws_channel_names_read())"
---

## What is the rule?
- A private channel is named to those who may open it. All others read "a private channel" in the same sentence.
- It is asked at the moment of reading: somebody who joins later reads the name, somebody who left does not. Nothing stored changes.

## Which function decides?
- `ws_can_read_channel($rights, $channel)` (`access.php`); there is no second rule. `ws_channel_told($viewer, $channel)` (`channel_names.php`) asks it, and for an application whether the channel is open to it as well.
- Without a viewer only a public channel is named. An assistant's reading passes the viewer with `assistant_reads`, a webhook delivery with `channel_app` (the application's id).

## What does a new sentence use?
- One built as it is read: `ws_channel_said($viewer, $channel)`, never `'#' . $channel['name']`.
- One that was kept: `ws_channel_names_held($viewer, $texts, $ids)` once for the whole list, then `ws_channel_names_read($text, $held, $ids)` for each text; `$ids` are the channels the box's own settings point at (`ws_channel_ids_in()`).
- The boxes of a flow's run come with it from `ws_flow_reader()` (`flow_readers.php`).

## What if the channel was renamed since?
- The kept text has a name nobody can look up. When the box's own channel is not open to the reader and a "#" word is left that is no channel they read, `ws_channel_names_read()` gives `null`, and the reader is told what ran instead.

## Why are names matched, not "#words"?
- A channel's name holds spaces and one name may begin another: the longest known name wins. Two channels of one name are named only where both are open. A name of digits alone is held by the box's settings only, since "#12" is a task's number too.

## And a name that is filled into a text?
- The channel somebody joined (`{{trigger.channel_name}}`, `{{channel}}`, the line of the start) comes from `ws_channel_filled($owner, $channel_id)`: a name is judged when it is filled, with the rights of the flow's owner or the action's creator at that moment; what is written stays. An owner who is gone reads "a private channel".
- So does the sentence of a post box, and of an assistant's job that may not be asked in its channel: `ws_channel_said()` with that person.

## Is a result a box passes on judged again?
- No. A flow's builder chose where `{{source_result}}` or a box's result goes, and who may read a sentence may pass it on. Judging it again at the far end would break the posts, mails and webhooks that carry a result on purpose.
- The builder is told so: "Add value" says it where "What it did" is offered (`workspace-flows-value-picker.md`).

## What does it cost?
- 2 queries for a list (the names, the memberships), none without a "#": 50 sentences on a site of 2,000 channels 4 ms (measured 2026-12-26).

## Tests?
- `tests/workspace_channel_names_test.php`.

Related: workspace-flows-run-app-names.md, workspace-app-text-names.md
