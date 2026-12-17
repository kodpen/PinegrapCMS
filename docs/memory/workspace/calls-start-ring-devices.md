---
name: calls-start-ring-devices
description: Calls (#15822): who may not write joins but never starts, no ring once calls are off, the ring tone resumed, the 45 s from the start's answer, device errors in own words
---

## Who may start a call, and who only joins?
- A member who may write in the conversation (`ws_can_post_channel()`) starts one; one who may not (a direct message whose other person left the team) joins a call already on there, never starts one.
- One rule in three places: `startsCalls()` in workspace_calls.js draws Voice call and Video call only with `view.post`; the channel head and the direct message head both pass `calls: !!CFG.calls, post: !!channel.can_post`; `ws_call_party_check()` refuses a start with "Only those who may write in this conversation start a call in it.".
- Before: the direct message head hid every call button (Join too) from who may not write, the channel head showed them, and the server never asked.
- `ws_call_party_person($viewer, $channel, $start)` asks `may_post` only for `ws_call_start`, so the one-second `ws_call_sync` costs no more.

## Does a ring outlive the Calls switch?
- No: `ws_call_rings_for()` answers null once `ws_calls_on()` is false (after the file check), and the screen drops a card no longer in `rings`. Before, a ring begun before calls were turned off showed until it ended.

## Why could the ring be silent, and what now?
- The ring's one `AudioContext` made before the person's first click starts suspended and stayed so for the page's life. `toneContext()` (`assets/js/pg_call_ring.js`, since #15882) resumes it on every ring and, while it is still suspended, on the page's next click or key (`pointerdown`, `keydown`).

## When do the caller's 45 seconds start?
- When `ws_call_start` answers (`call.since` set there), so the time the browser's permission prompt took is not taken from the caller's ring.

## What does a device's failure say?
- Never the browser's own message. `deviceErrorKey()`: refused (`NotAllowedError`, `SecurityError`) "Microphone or camera permission was denied.".
- Not found (`NotFoundError`, `OverconstrainedError`) named by `missingDevice()` from `enumerateDevices()`: "No microphone was found.", "No camera was found." (a video call) or "The microphone or camera was not found.".
- Busy (`NotReadableError`, `AbortError`) "The microphone or camera is in use by another program."; anything else "The microphone or camera could not be started.".
- What each key then does (a video call joined with the voice, the microphone's dialog with Try again, a toast): `deviceOutcome()`, `calls-failures.md`.
- After the devices were given, a server refusal shows the server's own (translated) words; a request lost on the network reads "The connection was lost.".
- Tests: `tests/workspace_calls_faults_test.php`.
