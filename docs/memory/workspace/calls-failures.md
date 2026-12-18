---
name: calls-failures
description: Call failures and a phone (#16011): a video call joined with the voice, the microphone's Try again dialog, an unplugged microphone, wake lock, Tap to hear, a pair that cannot connect
---

## What happens when a camera or microphone fails at the start?
- Owner (2026-12-16): one of the eleven call comforts (`workflow/decisions-made-workspace-75.md`, `calls-comforts.md`), built by #16011.
- `devicesGet()` asks the browser; a failure goes through `deviceOutcome()` (pure), from `deviceErrorKey()` and `missingDevice()` (`calls-start-ring-devices.md`).
- A video call with the camera missing (`call_no_camera`) or refused (`call_denied`) asks once more for the voice alone and joins: "No camera was found, so you joined with your voice." / "The camera is not allowed, so you joined with your voice." (a plain toast).
- A refused or missing microphone does not join: the call's own dialog (`askDraw()`, `role="alertdialog"`) says "The microphone is not allowed." with how to allow it in the address bar, or "No microphone was found." with plug one in; "Try again" runs `begin()` again, "Cancel" and Esc close it.

## What does a video call joined with the voice change?
- `mine.voiceOnly`: the camera button is disabled, "No camera in this call"; the camera select and the background buttons are not drawn; `camera(true)` sends `camoff`, so the others' tiles show the struck camera.
- Its offer keeps a `recvonly` camera line before the screen's (`held.cam`), so the screen's stays second.

## What when the microphone is unplugged in the call?
- Its track's `ended`: the window's line says "Your microphone was disconnected." (`hintKey()`, `micLostUntil`) and `useDevice('audio', '', true)` takes the browser's default one (the remembered choice kept). The line goes 8 s (`MIC_LOST_HOLD`) after a new one is taken; with none it stays.

## What does a phone get?
- The screen kept awake in a call (`wakeHold()`: `navigator.wakeLock.request('screen')`, asked again when the page is visible again); where the browser has none, nothing is said.
- "Tap to hear": `soundPlay()` calls `play()` on each member's tile; a `NotAllowedError` (`soundHeldBack()`, pure) shows a filled `pg-button` `.ws-call-hear` over the tiles; a tap plays every tile and hides it at once (`play()` can stay pending on a voice tile); a new refusal shows it again.

## What when a pair cannot connect?
- `pairState(since, madeAt, lostAt, now)` (pure): a connection never `connected` 30 s (`LOST_AFTER`) after it began is `unmade`; one broken 30 s after it was made is `lost`. `pairsOutcome()`: every pair gone ends the call, `call_unmade` when any was never made, else "The connection was lost.".
- A pair connected that carries nothing: `calls-no-media.md`.
- `unmadeKey()`: a call ended from the other side, never connected, after more than 15 s of trying reads the same (the other gave up a moment earlier).
- The ending shows the dialog "The connection could not be made." / "One of the two networks blocks a direct connection." with Close; a group with one unmade pair keeps going, its tile `is-lost` and the window's line saying the same sentence.
- Who may open the Calls card (`ws_calls_settings_allowed()`) gets one more line with a link: "A relay (TURN) in Site Settings › Channels › Calls lets such calls through." The screen config's `calls.relay` holds the card's address only for them; the guest page never has it.
- The Calls card shows under its relay fields, while no relay address is entered (`data-ws-calls-no-relay`, hidden as one is typed): about one pair in ten cannot connect directly and needs a relay.

## How was it checked?
- `tests/workspace_calls_failures_test.php`; screen check at 390 px on a sandbox (PR #16011).
- Only a real phone shows the wake lock, an iPhone's held-back sound, an unplugged microphone; a blocked network needs two real networks (`calls-comforts.md`, "What was not tried on a real phone?").

Related: docs/memory/workspace/calls-start-ring-devices.md, docs/memory/workspace/calls-marks.md, docs/memory/workspace/calls-settings.md
