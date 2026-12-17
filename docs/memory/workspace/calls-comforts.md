---
name: calls-comforts
description: The eleven Workspace call comforts (busy, ringback, Call back, quiet hours, In a call, muted marks, no camera, awake screen, Tap to hear), their rules, what a real phone must still try
---

## What was decided?
- Owner (2026-12-16, poll of agent channel message 2959): of the eleven things a reading of calls found missing, "Hepsi (A ve B)": all are built (`workflow/decisions-made-workspace-75.md`).
- Built in 2026.11.0 by #15828, #15931, #15955, #15982 and #16011. The faults the same reading found went to issue #15822 (`calls-start-ring-devices.md`).

## Which rules does a change keep?
- The rules of `calls-overview.md`. No table, no column, no setting: a mark between members is a signal kind (`calls-marks.md`), a line tied to its call a `ws_refs` row (`calls-call-back.md`).
- A site where nobody is in a call pays nothing more: what a read learns of calls it learns only while the stamp says one is live (`calls-signalling.md`).
- The guest page gets what a guest can use (the marks, joining with the voice, the awake screen, "Tap to hear", the connection's sentence); a guest still starts no call (`calls-guest.md`).
- Every sentence through `lang()`; a browser's own error text is never shown.
- Each member decides only about their own camera: a voice call that takes a camera keeps its kind in its lines, and nobody is asked to accept the picture.
- Never a word of whom a person is in a call with (`person-in-call.md`); the caller is never told that quiet hours held the ring (`calls-caller-side.md`).

## Which file holds which comfort?
- Ringback, "Calling {name}…", a sentence for each ending, busy, quiet hours: `calls-caller-side.md`.
- "Call back" and "Call them again", Voice call and Video call on a person's card, Channel info's People and a Direct messages row's "⋯": `calls-call-back.md`.
- "In a call" shown to colleagues, the API and the agents: `person-in-call.md`.
- The muted and camera-off marks, the camera turned on in a voice call: `calls-marks.md`.
- No camera, a refused microphone and "Try again", an unplugged microphone, the awake screen, "Tap to hear", a pair that cannot connect, the Calls card's relay line: `calls-failures.md`.

## What was left out?
- A call's history list, a decline with a message, adding a person to a call by name, a link to a call, key shortcuts, a share with the computer's sound, call routes for the Site API.

## What was not tried on a real phone?
- The screen kept awake through a call, and kept again after the phone is unlocked or the tab comes back; a phone's lock screen in a call.
- An iPhone holding the others' sound back: "Tap to hear" showing and the tap starting it.
- A headset pulled out in a call: "Your microphone was disconnected." and the move to the built-in microphone.
- A camera refused at the browser's own prompt; a network that blocks a direct connection (two real networks, no relay).
- The guest page's microphone dialog and "Tap to hear"; the keyboard over the call window.
- The ringback by ear; the busy person's banner on a phone; Safari taking a camera in a voice call.
- A touch screen shows no Direct messages row "⋯" (it shows on hover); the card and People are the doors there.

Related: docs/memory/workspace/calls-overview.md, docs/memory/workspace/calls-ring-everywhere.md
