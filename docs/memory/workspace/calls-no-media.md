---
name: calls-no-media
description: A call whose pair connects but carries no sound or picture (#16143): the window's line "No sound or picture is coming through.", the tile's lost mark, and what a real phone must still show
---

## What is said when a connected call carries nothing?
- Symptom (#16143): a laptop and an Android phone on one Wi-Fi connected, neither heard nor saw the other, and nothing said so; only a pair never connected had a rule (`calls-failures.md`).
- `pairSilent(connected, upAt, flowAt, now)` (pure, `assets/js/workspace_calls.js`): a pair `connected` that counted no new incoming packet on any line for 10 s (`NO_MEDIA_AFTER`) since it last became connected (`held.upAt`) or since the last packet (`held.flowAt`).
- `statsRead()` (every 2 s) moves `held.flowAt` when the packets received (`inbound()`) grew; `held.received` is kept across a broken spell.
- Then the window's line says "No sound or picture is coming through. One of the two networks may be blocking it." (`hintKey()` key `call_no_media`, after `call_unmade`), the tile takes `is-lost`, and who may open the Calls card sees the relay line, as for an unmade pair. The call is not ended: it goes back to normal once packets come.

## Why packets and not sound?
- A muted microphone and a camera turned off keep sending (silence, dark frames: `track.enabled = false`), so a pair with nothing arriving has a blocked or broken route, never a quiet person.

## Is it said on both sides?
- Each side counts what it receives, so a call that carries nothing either way says it on both; a call that carries one way only says it on the side that receives nothing. No signal is sent between them.

## What was not tried on a real phone?
- Android Chrome with laptop Chrome on one Wi-Fi was not tried. To look at: the candidate pair chosen (`chrome://webrtc-internals`; on one network the host candidates are mDNS names), `bytesReceived` of each inbound track, `connectionState` on both sides, whether the remote tracks are `muted`.
- Whether the speaking frame came from sound that arrived: it is drawn from the remote stream's analyser (`listen()`), so a green frame with no sound points at playback (`play()` pending or held back) rather than the route; then this rule stays silent and "Tap to hear" is what should show.

## Tests?
- `tests/workspace_calls_failures_test.php` (node).

Related: docs/memory/workspace/calls-failures.md, docs/memory/workspace/calls-notification.md
