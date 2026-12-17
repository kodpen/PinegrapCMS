---
name: calls-ring-card
description: A call's card on every panel and Workspace screen (CRE2, #15882): one script, the bell's look, 5 s while a call is live, the worker's word, Decline, Accept in a new tab
---

## Where does the card show?
- On every panel screen and every Workspace screen: `assets/js/pg_call_ring.js` (`PGCallRing`, served in `backend.min.js`). The Workspace's channel screen hands its rings to the same script; it draws no card of its own.
- At the top right under the top bar, `.pg-call-rings` at z-index 2070: above a drawer, a dialog (moved into the top open one with `pgUI.hostLayer()`), the Assistant column and a guided tour's veil (2050/2060). Full width at the top under 576 px. No focus taken; Escape does nothing.
- Look A: `pg-card`, a teal `pg-icon-tile` (telephone or camera), "{name} is calling you" (`pg-title-status`), "Voice call" / "Video call" (`pg-text-meta`), Decline (`pg-button-danger`) and Accept (`pg-button-fill`). The words come with the ring from the server (`ws_call_notice_words('ringing', …)`), the notification's own; Decline and Accept from the panel's `translate` map.
- Not shown in a browser without WebRTC, nor during a call: a call of two to a person in another call is answered busy at its start (`calls-caller-side.md`). None shows inside the person's quiet hours.

## Which look brings it?
- The bell's 20 s look (`check_unread_notifications`) answers `calls` (`pg_panel_call_look()`, `ws_call_frame_look()`): live, rings, the sound switch's key. Without the stamp file `data/temp/ws_calls_live` it is one file check and the Workspace's code is not loaded (`calls-signalling.md`).
- While a call is live on the site (one indexed query, only while the stamp exists) the page looks again every 5 s until none is.
- A push whose pending line is a call (`push_pending` item `call: true`): `sw.js` posts `{pg: 'call-ring'}` to the open pages, which look at once.
- The channel screen's 4 s look (`ws_sync`) still rings too; while it spoke in the last 10 s the bell's look is not heard (`heeds()`).
- A hidden tab looks for nothing; the device's banner is what reaches the person there.
- Each card goes by itself when its ring ends: the ring carries `ends_in` (seconds left of the 45 s, `ws_call_rings_for()`), and the card a timeout of that (`ringLasts()`). Before, a card and its tone stayed past the ring whenever no look ran to take it away (a hidden tab, a channel screen whose look stopped), found by a calls bug hunt.

## What do Decline and Accept do?
- Decline asks `ws_call_decline` from any screen (the page's `software_token`).
- Accept on a Workspace screen joins in place (`PGWsCalls.ringReady()` attaches the Workspace's part); on the channel screen the call's conversation opens too.
- Accept on another panel screen leaves `pg_call_accept` in `localStorage` (call, channel, kind, caller, time) and opens `workspace.php?channel=N` in a new tab, so the screen's work stays. The Workspace reads the mark once (`PGCallRing.claim()`), good for a minute, and joins. No address accepts a call by being opened.

## Tones?
- Two short tones every 2 s while a card rings, under the Workspace's sound switch: outside the Workspace the same `localStorage` key, which the server names (`ws_call_sound_key()`, as `soundKey()` in workspace.js).

## How was it checked?
- `tests/call_ring_card_test.php` (the pure parts under node, the words, the key, the look's order of checks, the wiring). On a sandbox with two signed-in browsers (fake devices): the dashboard (card over the "What is this site for?" dialog), the orders list (over the guided tour, Decline ended the call and read the line), the Workspace's start (Accept joined in place), another open channel (0.8 s), 390 px and dark; Accept from the dashboard joined in a new tab.
