---
name: assistant-talk-store
description: Plan assistant-talk, step AT1 in detail: the talk as a Workspace conversation of its own kind with one person, found or made, its gates copied from the direct message, every reader that leaves it out
priority: 6
---

## Where is the talk kept?
- As the owner's schema answer says (`workflow/decisions-made-schema-67.md`): a `ws_channels` row of a kind of its own, `assistant`, whose one member is the person; its lines are `ws_messages` rows. One migration step of the open version adds the kind's value, the columns and the small table that answer names, with the idempotent helpers, run twice on a dev database.
- A probe `ws_talk_ready()` keeps the code silent until the step has run, as `ws_direct_ready()` does.
- `ws_talk_open($viewer, $assistant)` finds the person's row for that assistant or makes it; two made at once keep the older, as `ws_direct_open()` does. `$assistant` is `ai` or `claude`, the tags `ws_ai_requests.agent` already uses; another tag is refused.
- No name, topic, owner or department; the row is never archived, renamed, shared or deleted from a screen.

## Who reads and writes it?
- Copy the direct message's gates (`workspace/direct-messages.md`), in `access.php`: read and post for its one person while the right "May use assistants" is theirs and the assistant is switched on; manage never; no inspection; no application, the person's own API session only.
- Actions are classed as `ws_direct_action_classes()` classes them: sending, editing and deleting one's own line, files, search, sync answer; pins, checklists, calls, threads, forwarding into it, members and settings are refused with one sentence, "A talk with an assistant takes messages only."
- Every reader of `ws_channels` leaves the kind out by name. `tests/workspace_mail_room_hidden_test.php` classes each reader for `direct`: add `assistant` to it, so a reader not classed fails the test.
- Events are quiet (`ws_direct_event_quiet()`'s list): no webhook, flow start, scheduled action or outside target for a talk's line. The export, Today's talk, the Privacy centre's inventory and the File Manager treat it as they treat a direct message.
- The assistant's answer raises no inbox line, bell or push while the panel that asked is open; a closed one gets the bell's line once, with the place "Assistant".

## What must not be skipped?
- `tests/workspace_assistant_talk_test.php`: the row found and made once; every gate; each action's class; a second person refused on every road named in `assistant-talk-rules.md`.
- The migration step run twice on a dev database; the PR body names the `[SCHEME]` item.
- `workspace/assistant-talk.md` is written; `workspace/direct-messages.md` is not changed.

## Done when?
- The test above, `tests/workspace_direct_test.php` and `tests/workspace_mail_room_hidden_test.php` pass.
