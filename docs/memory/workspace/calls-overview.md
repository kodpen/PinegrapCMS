---
name: calls-overview
description: Start here for Workspace voice and video calls (three rounds, the last closed 2026-12-17): what is built, the rules every change keeps, what is left out, which file answers what
---

## What are Workspace calls?
- Voice and video calls in the Workspace, browser to browser (WebRTC, a mesh of every pair), between two people, a channel's members (four at most) and a guest in its room; screen sharing, several members at once. Owner (2026-11-20): agent channel message 9832, scope poll 157 ("Aşamalı"), tables poll 158 (`workflow/decisions-made-workspace-40.md`, `workflow/decisions-made-schema-29.md`).
- Owner (2026-11-24): the second round (message 12760): remembered devices, a call that survives a click on an order, several shares, a growing window, a modern call's usual features, background removal (`workflow/decisions-made-workspace-50.md`).
- Owner (2026-12-16): the third round: a call reaches the person on every screen and on their phone, a group's call notifies without ringing (`calls-ring-everywhere.md`); the eleven comforts a reading found missing (`calls-comforts.md`).
- About one pair in ten needs a relay (TURN) the site's owner enters.

## Which rules does every change keep?
- No library, no CDN, no outside service but the Calls card's STUN and TURN addresses and the background effects' pinned files (`calls-background.md`). No recording, no transcript, nothing of the media stored. No schema beyond the first round's tables: new marks are signal kinds (`calls-hand.md`, `calls-marks.md`).
- No push service of its own: a call writes the person a `call` inbox line, which the site's own push queue sends to their devices (`calls-ring-everywhere.md`).
- The signalling rides the existing live reads; an idle channel costs one file check (`calls-signalling.md`). A change must not raise that.
- What the browser remembers (devices, mute, camera, size, background) is one `localStorage` key, never sent to the site (`calls-choices.md`).
- Texts through `lang()`, never a browser's own error text; look A (`pg-icon-button`s, an active one `is-active` with `aria-pressed`); a change of the window's look goes into both `backend.src.css` and `workspace_guest.css`; tests for the server's rules and the pure browser parts.
- `Permissions-Policy` keeps `camera=(self), microphone=(self)` (`waf/waf-security-headers-hsts.md`).

## What is left out?
- Recording and transcripts (poll 157), more than four people (it would need an outside meeting service), a call that follows the person onto another panel page (`calls-leave-page.md`); a call's history and the rest `calls-comforts.md` lists.

## Which file answers what?
- Tables, who may, limits, API: `calls-server.md`. The live read of a call: `calls-signalling.md`. The Calls card, STUN/TURN: `calls-settings.md`.
- Two people, the ring, the window: `calls-screen.md`. A group of four, Join, the speaking mark: `calls-group.md`. A guest: `calls-guest.md`. The channel's call lines: `calls-lines.md`.
- Sharing and the stage: `calls-share.md`, `calls-share-stage.md`. Phone, ICE restart, a closed tab, a second window: `calls-endurance.md`.
- Remembered devices, Speaker or headphones: `calls-choices.md`. Larger / smaller, Full screen, a pin: `calls-window.md`. Links in a new tab: `calls-leave-page.md`. Pop out: `calls-popout.md`. Raise hand, "You are muted": `calls-hand.md`. Blur and Remove background: `calls-background.md`.
- Who starts and who only joins, a device's error in words: `calls-start-ring-devices.md`.
- The call's notification: `calls-notification.md`; its card on every screen: `calls-ring-card.md`; a group's line and silent card: `calls-group-ring.md`.
- Ringback, endings, busy, quiet hours: `calls-caller-side.md`. Call back, calls from a person: `calls-call-back.md`. "In a call": `person-in-call.md`.
- Muted and camera marks, a voice call's camera: `calls-marks.md`. No camera, the microphone's Try again, wake lock, Tap to hear, unmade pairs: `calls-failures.md`.
- A new part gets its own `calls-<part>.md`, which names its PR, and a line here.
