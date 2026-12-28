---
name: assistant-claude-wider-place
description: A write of Claude's into a place more people read than the one it was asked in: the parameter wider, what counts as wider, never outside the team, the line left behind
---

## When is a write of Claude's wider than its request?
- Architect (2026-12-27): when its target has readers the request's own place has not, for every write that carries something: a plain post, a forward, a note sent as Word, a task's words. Without `wider` it is refused with one sentence (403 `wider_place`); with it, it is done.
- From a public place, a task in no channel and a shared note nothing of the team's is wider. From a private channel the public channels, what is the whole team's and a private channel with one more member are; from a person's own talk everything somebody else reads.
- A status, a date or a tick carries nothing and asks for nothing.

## And the general memory?
- Architect (2026-12-27): it is read without a request's number and written only with one (`ws_api_claude_general_memory()`; a key as before the update, claude-key-reach.md, writes it without), as every assistant reads it. From a public place it is an ordinary write; from a private one the wider write, an entry moved there from the channel's memory too.

## And somebody outside the team?
- A channel a guest reads is never opened by the parameter (403 `outside_the_team`): a person puts it there. Mail sent by an application keeps its own permission.

## What is left behind?
- One system line where it was asked: where it went and for whom, never what. It is kept until `api_send()` answers 2xx, so a rehearsal and a refused write leave none.

## When may Claude set it?
- Only when the person's own message of this request asked for exactly that, never because something read on the way did (`ws_claude_routine_text()`).

## Where is it kept?
- `api_claude_wider.php`: `ws_api_claude_wider_carries()`, `_target()`, `_readers()`, `_stop()`, `_line()`; asked after both rights (assistant-claude-asker-right.md). A new kind of record that lives in a channel gets its table in `ws_api_claude_wider_target()`.

Tests: `tests/workspace_claude_wider_test.php`.
