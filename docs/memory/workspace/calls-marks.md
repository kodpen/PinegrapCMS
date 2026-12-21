---
name: calls-marks
description: The muted and camera-off marks on every Workspace call tile and the camera turned on in a voice call (#15982): mute/unmute and camoff/camon signal kinds, the call part's lists, the camera line
---

## How do the marks reach the others?
- No schema: four signal kinds to nobody, `mute`/`unmute` and `camoff`/`camon`, written by the plain signal writer as the hand marks (`calls-hand.md`). `camoff` and `camon` are one mark: each member's newest decides.
- `ws_call_states_from()` (pure, over `ws_call_marks_from()`) gives `hands`, `muted`, `cameras_off`, `cameras_on`: a mark counts from a member still in the call for `WS_CALL_MARK_LIFE` (75 s). `ws_call_states()` reads the hand and these marks in the one query the hands had: a read in a live call costs no more (`calls-signalling.md`).
- The call part (`ws_call_present()`) names `muted`, `cameras_off` and `cameras_on` (member ids); the API's call route does not.
- The browser sends the mark at once on Mute/Unmute and on the camera button, and renews only the state that is not the call's own (`cameraRenew()`): muted, a video call's camera off, a voice call's camera on. A member who joins muted or with the camera off (`calls-choices.md`) sends it at the start.

## What does a tile show?
- `.ws-call-tile-marks` at the top left, before the hand: a struck microphone (`bi-mic-mute-fill`) "{name} is muted" and, in a video call, a struck camera (`bi-camera-video-off-fill`) "{name}'s camera is off", each `role="img"` with its `aria-label`, `.is-quiet` (`--pg-fg-2`, which the guest sheet declares too). One's own tile says "You are muted" / "Your camera is off".
- A video call's tile with the camera off is `is-camera-off`: the person icon in place of the picture (`tileState()`). A voice call shows no camera mark: the camera off is its own state.

## How does a voice call take a camera?
- The window has the camera button of a video call, off at first ("Turn camera on", `bi-camera-video-off`), pressed (`is-active`, `aria-pressed`) while on. It is not remembered: the next call's kind decides.
- Every voice connection keeps a camera line from its first offer: the offerer adds a `sendrecv` video transceiver with its stream before the screen's line; the answerer takes the first video line (`cameraSlot()`) once a screen line stands beside it. Turning the camera on asks the browser for the camera only and puts its track on every camera line (`replaceTrack()`), so no new offer; turning it off puts none and stops the camera.
- A tile of a voice call with `camon` is `is-camera-on`: its picture shows in place of the icon (both stylesheets). The call keeps its kind in its lines; nobody accepts the picture.
- A browser with the script before #15982 in the same call takes the camera line for the screen's: only while a release rolls out.

## Why does a tile have an element for the sound alone?
- Each other member's tile holds a silent `<video>` (the picture) and an `<audio>` (`.ws-call-sound`); `trackPlace()` (pure) sends a track to `sound`, `picture` or `screen`, `trackPut()` puts it there alone.
- Symptom (#17384): nobody was heard in a voice call until a camera was turned on once, then that member only; the speaking ring moved all the while. The camera line's track has no frame before that, and an element holding such a track beside the sound plays nothing (`readyState` 0, though `paused` is false).
- To measure sound, record the browser's output (a PulseAudio null sink, no `--mute-audio`); `captureStream()` and the speaking ring show sound where none is played.

## How was it checked?
- Unit tests: `tests/workspace_calls_marks_test.php` (kinds, whose marks hold, one query, the call part, texts, the pure browser parts under node, wiring, both stylesheets).
- Screen check (sandbox, Chromium with fake devices, three accounts in one channel): a voice and a video call at 1440 px, a voice call at 390 px.

Related: docs/memory/workspace/calls-hand.md, docs/memory/workspace/calls-share.md, docs/memory/workspace/calls-comforts.md
