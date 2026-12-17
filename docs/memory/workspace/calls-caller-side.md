---
name: calls-caller-side
description: The caller's side of a Workspace call of two (#15931): ringback, "Calling {name}…", the away line, a sentence for each ending, busy in another call, the ring held in quiet hours
---

## What does the caller hear and read while it rings?
- Owner (2026-12-16): one of the eleven call comforts (`workflow/decisions-made-workspace-75.md`, `calls-comforts.md`), built by #15931.
- A ringback made in the browser (no sound file): `PGCallRing.ringback(on)` in `assets/js/pg_call_ring.js`, two pitches (440 and 480 Hz) for 1.5 s every 4.5 s, on the ring's own `toneContext()`, under the same sound switch (`soundOn()`).
- `workspace_calls.js` turns it on in `status()` while `ringbackOn()` (pure) holds: the start answered, an outgoing call of two, nobody else came yet; `finish()` turns it off.
- The window's head then reads "Calling {name}…" (`call_calling_to`) in place of the name, its state hidden (the name and a state beside it squeezed the name to "ays…"); a group still reads "Waiting for others…".
- `ws_call_start` answers `away: true` when the person was not seen lately (`ws_seen_recently()`); the window then shows a quiet line under its head (`.ws-call-hint`, `pg-text-meta`): "{name} is not at the Workspace now. Their devices were notified." (`hintKey()`, pure).

## What does each ending say?
- `endKey()` (pure), applied to every outcome of an outgoing call of two nobody came into: ended on the other side while it still rang: "{name} declined the call."; rung out (the window's own 45 s): "{name} did not answer.". No column says why a call ended: the window rings out by itself, so an earlier end came from the person rung.
- Busy: "{name} is in another call." (the server's sentence, a plain toast, not a fault). One's own Hang up says nothing. A joiner, a group and a call that took place keep their words.

## What is busy?
- On a start in a conversation of two (not a guest room), the other person (`ws_call_rung_person()`, pure) with a live place in a live call of another channel (`ws_call_places_of()`, `ws_call_busy_place()`, pure) is busy. Read only on a start.
- `ws_call_start_busy()`: the call row is made and ended at once (`ws_call_end_row()`, writing the missed line, `calls-lines.md`), then the person gets the missed call's line and banner (`ws_call_notice_send_to()`, after the end so it reads missed), and the start answers `ok: false`, code `busy`.
- The busy person's window gets a `called` signal (from member 0, to their live place, body the caller's name). Only the server writes it: `called` is not in `ws_call_signal_kinds()`, so a browser cannot send it. The window shows "{name} called you" under its head for 10 s (`CALLED_HINT_HOLD`). Their call is never interrupted and nothing rings.

## Quiet hours?
- `ws_call_rings_for()` gives no ring and no group card while `ws_quiet_hours_delay()` says the person is inside their quiet hours: asked once a look, only when a candidate call exists. The call rings out on the caller's side ("did not answer"); the notice waits for the range's end (`ws_notify()`). The caller is not told why.

## Tests?
- `tests/workspace_call_caller_test.php`. Screen check on a sandbox with two and three accounts (the PR's "Screen check"); the ringback itself is not heard there.
