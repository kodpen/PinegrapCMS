---
name: calls-background-stall
description: A call's background effect (#16141): its track sent at once, never the bare camera while chosen, the stall watch, the give-up that turns the camera off, the steadier mask
---

## What is sent while an effect is chosen?
- Only the effect's track. `PGWsCallBackground.start()` returns `{ track, ready, stop }` at once: the canvas track goes on the connections before the segmenter has loaded and carries no frame until the first is drawn. The camera's own picture is never sent; the Camera blurring by itself is held dark until `applyConstraints` resolves.
- A remembered effect starts in `backgroundStart()` before `ws_call_join`, so no connection gets the bare camera. Not offered here (switch off, browser cannot run it): the call starts with the camera off and "Background effects are not available here, so your camera is off. Turn it on to send it without an effect.".

## When is an effect given up?
- `stallRule()` (pure), checked every 500 ms: no first frame 5 s after the segmenter is ready gives up ("The background effect could not be started, so your camera was turned off. Turn the effect off to send your camera without it."). Running and in sight, 2 s without a drawn frame rebuild the segmenter once (closed and loaded again); 2 s more give up ("The background effect stopped, so your camera was turned off. …").
- A hidden page or a dark camera (camera button off, track disabled) only waits; the counts start again when it is seen. A frame after a rebuild ends that stall.
- The 5 s count from the segmenter's start, not the click: the first load fetches about 15 MB. A load that fails gives up at once.

## What does a give-up do?
- `backgroundGiveUp()`: the effect is stopped, the camera turned off as its button does (`camera(true)`, the camoff mark on every tile), the toast says why. The effect stays chosen (`mine.effectDown`): the camera button starts it again and the camera comes on with its first frame; turning the effect off sends the camera's own picture. Nothing remembered changes.

## How is the cause named?
- The first refused frame of an effect: one `console.warn` with the segmenter's error. A give-up: one `console.warn` "Background effect given up: no frame from the timer|video|segmenter." with the counts since the last drawn frame (`starvedPlace()`, pure).

## How do frames follow the camera?
- `requestVideoFrameCallback` on the helper video, one segmentation a camera frame; a 24 a second timer where the browser lacks it. The helper video and the sent canvas are kept in the document, fixed, 1 px, `opacity: 0`, no pointer events, never `display: none`, as a precaution in every browser; a paused video is played again by the watch.
- Chromium 2026-12-17 (fake camera): a video outside the document advances too (60 frames in 2 s). Firefox, Safari, Edge not checked.

## Can two effects run at once?
- No. `backgroundSet()` switches synchronously: the effect before is stopped in the same call, hang-up stops the one running or still loading (`stop()` cancels the load). The clicked button is disabled and `aria-busy` until its effect draws.

## How is the mask steadier?
- `softAlpha()`: smoothstep from 0.35 to 0.65; `alphaMix()`: 0.6 this frame, 0.4 the frame before. Not yet settled on a picture from a dim room.

## What was run?
- Chromium, fake camera with a portrait, pinned files: first frame 60–360 ms, about 24 frames a second sent and 30 segmentations a second with each effect; refused frames gave up at 4.4 s naming the segmenter; refused from the start rejected at 5.0 s; two quick switches left one pipeline. Not run: the call window itself, a real camera, a dim room. Tests: `tests/workspace_calls_background_test.php`.
