---
name: poll-result-names-hunt
description: Bug hunt of a poll's result line (ws_poll_close()): # tags in the question now stay tags drawn per reader; what read clean and what is left open
---

## What was the fault?
- The result line ("Poll result: … - question", the tie and the no-vote lines) put the question through `ws_plain_line()` with the asker's rights and stored the words for every reader of the channel.
- Message tags already read `Message #N`, but every other `#` tag was named as the asker reads it: a private channel's `#name`, a page's, contact's or file's name, a task's or plan item's title. A channel member who may not open them read the name.

## What does it do now?
- `ws_poll_close()` resolves only `@` tags with the asker (a person, department or application reads the same to everyone) and keeps every `#` tag as the tag itself (`ws_plain_refs_kept_as_tags()`, render.php). Each reader's view draws it by their rights, "Private channel" or hidden where they may not see it.
- `@` tags are not kept: kept, they would mention the people again through `ws_message_send()`.
- The `workspace.poll.closed` webhook's `question` reads as a message webhook's `text` does: `#` tags as neutral words of their kind (`tags-neutral-in-shared-texts.md`).
- Tests: `tests/workspace_poll_result_names_test.php`.

## What read clean?
- Poll options are stored as typed and drawn per reader; no plain resolving.
- `agent_queue.php` and `delegation.php` resolve with the asker for the asker's own agent: the asker's view is right there.
- `/remind` from a reply (commands.php) fills a personal plan.

## What was left open, and how is it closed?
- A discussion's title and the webhook and flow texts (`workspace.message.created`, `workspace.task.note_added`, `workspace.poll.closed`'s `question`, `workspace.flow.mentioned`) named `#` tags as the writer reads them. Since PR #16901 they read each one as a neutral word of its kind (`tags-neutral-in-shared-texts.md`).
