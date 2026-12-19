---
name: tags-neutral-in-shared-texts
description: Texts read by others than their writer (a discussion's title, a task made of a reply, webhook and flow texts) read a # tag as a neutral word, a message tag as its number (PR #16901)
---

## What is the rule?
- Architect (2026-12-19, agent channel note 39): in a plain text read by others than its writer, a non-message `#` tag reads as a neutral word of its kind. A message tag keeps `Message #N`, and an `@` tag keeps its name. Reason: titles and outgoing texts must not carry the name of a private record (a private channel, a page, a contact, a file).
- The words come from one helper, `ws_tag_neutral_label()` (render.php): "a channel", "a page", "an order", "a contact", "a user" (a user account), "a file", "a task", "a plan item", one word for each record kind, and "a record" as the fallback. A test fails when a `#` tag kind has no word of its own.
- Architect (2026-12-19, agent channel message 4390): the rule follows the reader, not the place; a tag name frozen into a text someone other than the writer reads is neutral, so a task made of a reply writes the neutral name.
- "a person" was already a language key meaning "per person", so contacts and user accounts read "a contact" and "a user".

## How is it asked for?
- Pass `$neutral = true` to `ws_plain_text()` / `ws_plain_line()` / `ws_plain_excerpt()`. `ws_plain_refs_neutral()` builds the `#` refs, and they win over refs passed in. Only `@` tags are resolved with the viewer.
- Do not write a second list of words or call `ws_message_refs_as_numbers()` before the option: the option already reads message tags as numbers.

## Where is it used?
- A discussion's title (`ws_thread_start()`, threads.php).
- The title of a task made of a reply (/task typed as a reply without a text): `ws_command_task_reply_title()` in commands.php, called by `ws_command_task()`. The description, filled only from the writer's own message, keeps its tags as tags, drawn by each reader's rights. `ws_command_task_suggest()` writes nothing for a reply. Tests: `tests/workspace_command_task_neutral_tags_test.php`.
- `workspace.message.created` `text` (`ws_message_send()`), `workspace.task.note_added` `text` (`ws_task_note_add()`), `workspace.poll.closed` `question` (`ws_poll_close()`), and `workspace.flow.mentioned` text (`ws_flow_mention_after_send()`).
- The webhook words go through `lang()`, as `Message #N` does, so they come in the language of the request that announced them. The payload descriptions in `webhook_payloads.php` say so.
- Tests: `tests/workspace_thread_neutral_tags_test.php`.

## What is not covered?
- A poll's result line is a stored chat line drawn for each reader, so it keeps `#` tags as tags (`poll-result-names-hunt.md`).
- `workspace.app.mentioned` resolves with the app owner's rights and goes only where the app reads the channel.
