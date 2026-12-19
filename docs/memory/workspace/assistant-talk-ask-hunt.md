---
name: assistant-talk-ask-hunt
description: Bug hunt of asking in an assistant talk: the fault fixed (Pinegrap AI answered a talk's later question first), what is sound, the Studio tab's bell question answered
---

## What was read?
- `includes/workspace/assistant_talk_ask.php` whole, and its callers for reading: `ws_message_ask_assistants()`, `ws_ai_after_send()`, `ws_claude_after_send()`, `ws_ai_kick()`, `ws_ai_finish_fail()`, `ws_ai_deliver()`, Claude's list, claim, `/answer` and `/fail`, `ws_notify()`, the column's stamp (`includes/fn/assistant_panel.php`), the Studio's tab (`includes/fn/designer_ai_talk.php`).

## What was fixed?
- Pinegrap AI could answer a talk's later question before an earlier one. `ws_ai_kick()` first takes a sent or running request that is not held, then the oldest queued one. An earlier question held by an edit box (`agent-edit-hold.md`) or by a Studio request waiting for the browser (`agent-browser-wait.md`) was passed by, and the next line of the same talk was claimed and answered first.
- Now the queued pick also carries `ws_talk_queue_free_sql()`, as Claude's list, dispatch and claim did. Other talks and channels are not held up: only that talk's later question waits.
- Test: `tests/workspace_assistant_talk_ask_hunt_test.php` (red before the fix).

## What was checked and is sound?
- Who: a line asks only in the talk it was written in; the answer is written through the talk's person under `ws_talk_can_post()`, which also refuses when "May use assistants" is off or the assistant is turned off, so no line is asked then.
- The place tag is built only by `ws_talk_place_for()` (actions.php and the Studio); `ws_message_send()` keeps only what `ws_talk_place_parse()` reads; a record goes in only when the asker may open it; the label is read with the viewer's rights, the kind alone without them. Malformed, too long, unknown origin or screen: no place.
- Refusals: the spent quota is `used >= limit`; the words are `lang()`, written in the asker's language at the send.
- Ringing: one unread bell line per talk (`ws_notify()` folds message 0); a failure line rings as an answer does; New conversation cancels the talk's open requests.

## What is left open?
- Open in one tab and shut in another: shutting removes the stamp at once; the open tab writes it again at its next read, so an answer in between rings once.

## Does an answer read in the Studio's Assistant tab ring the bell?
- Asked by the hunt: only the panel column refreshed the open stamp, so an answer to a line asked in the Page Design Studio's Assistant tab rang the bell and sent a push while the person read it there.
- Architect (2026-12-19, agent channel note 39): B. The Studio's tab in sight counts as the Assistant open: no bell and no push for the answers while it is, with the column's stamp and time. Done in #16917; the rule: `assistant-talk-ask.md`.
