---
name: calls-hunt
description: Bug hunt of Workspace calls after the call comforts (#16303): what was fixed (notice Unmute remembered, the call dialog's Tab, the Calls card test's error text), what read clean, what was left
---

## What did the hunt of 2026-12-18 fix?
- The "You are muted" notice's Unmute was not remembered: the next call started muted again. It now saves `muted: false` as the Mute button does (`mutedDraw()`, `calls-choices.md`).
- The call's own dialog (`askDraw()`: a refused or missing microphone, a connection not made) is `aria-modal`, but Tab left it for the page under the scrim. Tab and Shift+Tab now go round its buttons and its relay link.
- The Calls card's "Test the connection" showed the browser's own error text ("Failed to fetch", a JSON parse error) and read "Nothing answered" for a lost request. It now shows a refusal of the server as it came, else "Something went wrong. Please try again." (`calls-settings.md`).
- Tests: `tests/workspace_calls_comforts_hunt_test.php`.

## What read clean?
- Server: the mark kinds and `ws_call_states_from()` (each member's newest mark, the 75 s life, the one query), busy and the `called` signal, quiet hours in `ws_call_rings_for()`, the group card, decline with a guest in the call, the sweep, `in_call` from live members only.
- Browser: the keep-alive's renewals (`keepAlive()`, `cameraRenew()`), `tileState()` and `marksDraw()`, a voice call's camera line for offerer and answerer and for a member who joins after the camera is on, a video call joined with the voice, the unplugged microphone's fallback, the wake lock asked again on sight, "Tap to hear", `pairState()` and the ending sentences, the guest page's hooks.
- Both stylesheets carry the same call selectors.

## What was left?
- A start that the server turns into a join (two people pressing Call at once, or Call back while the other's call is live) keeps `outgoing`: the window reads "Calling {name}…" and plays the ringback for a second, until the first read finds the other member. Not fixed: rare, and it ends by itself.

Related: docs/memory/workspace/calls-overview.md, docs/memory/workspace/calls-failures.md
