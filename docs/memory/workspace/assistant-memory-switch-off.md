---
name: assistant-memory-switch-off
description: "Use my memory" off and an assistant is asked to keep something: what is refused, what it is told, when the general memory still gets its card, off or no memory at all
---

## What happens when "Use my memory" is off and a person asks to keep something?
- No card for another memory. The assistant says that the switch is off and where it is (Assistant column, "…", My memory) and offers the general memory only as a question (#22369). Before, `remember` offered `general` as its one memory, so a private note got a card for the memory every assistant and agent reads, under an answer that said "your memory".
- The words are in one place, `ws_memory_own_off_told()` (`includes/workspace/assistant_memory_write.php`): the description of `remember` for Pinegrap AI and a model assistant, a line of Claude's request (`ws_assistant_memory_told()`), and every refusal below.

## Which writes are refused?
- `ws_memory_record_sent()`, one road for Pinegrap AI, a model assistant and Claude's `changes`; only for a new record, in the person's private windows:
- `memory` left out, or `mine`.
- `general` named by the assistant while the person's own message asks for their own: "belleğime", "my memory", "hatırla", "remember", with no general memory named (`ws_memory_record_own_asked()`, Turkish and English). In another language, and for "save to memory" without whose, the words the assistant was given decide.
- A person who names the general memory gets its card as before, and so does a plain "yes" to the assistant's question.

## How is "off" told apart from having no memory of one's own?
- `ws_assistant_memory_reach()` answers `off` beside `person`: true only where the person's own memory would be read here and a stored 0 holds it back (`ws_memory_person_off()`). Before the schema step, for nobody of the team, after a failed read, and in a channel, a task or a note it is false, and no switch is named.

## And an application's own routes?
- `workspace.memory.mine.*` answer 403 `memory_paused`, `workspace.memory.general.create` names its memory itself: neither falls to another memory (`channel-memory-api-permissions.md`).

Tests: `tests/assistant_memory_write_test.php`, `tests/assistant_memory_test.php`.

Related: assistant-memory-writes.md, assistant-my-memory.md, channel-memory-kinds.md
