---
name: call-comforts
description: Plan (owner 2026-12-16): what Workspace calls lacked: busy, ringback and endings, Call back, calling from a card, quiet hours, In a call, marks, video, devices; steps CLC1-CLC6
priority: 5
---

## What is it for?
- Owner (2026-12-16, poll of agent channel message 2959): the eleven things a reading of calls found missing, "Hepsi (A ve B)" (`workflow/decisions-made-workspace-75.md`).
- How each is put together: `plans/call-comforts-before.md` (CLC1 to CLC3) and `plans/call-comforts-during.md` (CLC4, CLC5).

## What holds for every step?
- The rules of `workspace/calls-overview.md`: no library, no outside service, nothing of the media stored; a new mark between members is a signal kind, never a column.
- No table, no column, no setting. A step that cannot do without one asks (Working mode 10).
- A site where nobody is in a call pays nothing more: what a read learns of calls it learns only while the stamp says one is live (`workspace/calls-signalling.md`).
- The guest page gets what a guest can use (the marks, joining with the voice, the awake screen, "Tap to hear", the connection's sentence); a guest still starts no call.
- Every sentence through `lang()` with its Turkish (`tools/tr_add.php`); a browser's own error text is never shown.
- Not in this plan: a call's history list, a decline with a message, adding a person by name, a link to a call, key shortcuts, a share with the computer's sound, call routes for the Site API.

## The steps (claim as `[plan:call-comforts] CLC1 — …`)
The plan's holder marks lines `free`; a line without the word waits. A `free` line that says "after" is given out once the steps it names have landed. CLC1, CLC2, CLC4 and CLC5 change the call's script one after another, after the steps of `plans/call-ring-everywhere.md` and the fix of issue #15822, never two at once.

- CLC1 (M) `free` after CRE3 of `call-ring-everywhere` and #15822: the caller's side: the ringback tone, a sentence for each ending, busy, quiet hours. Tests of the endings and of who is busy, red first. Screen check with two and three accounts.
- CLC2 (M) `free` after CLC1: "Call back" on a missed call, and Voice call and Video call on a person's card, the direct message list and People. Tests of who is offered the buttons. Screen check: each door at 1440 and 390 px.
- CLC3 (S) `free` "In a call" shown to colleagues, beside the person's own status. Tests of the pure rule. Screen check: a member row, a person's card, the direct message's head.
- CLC4 (M) `free` after CLC2: the marks for muted and camera off on every tile; the camera turned on and off in a voice call. Tests of the marks' signal kinds and the pure browser parts. Screen check with three accounts.
- CLC5 (M) `free` after CLC4: no camera, a refused microphone and "Try again", the awake screen, "Tap to hear", the sentence when a pair cannot connect and the Calls card's hint. Tests of which sentence each failure gives. Screen check: a phone's width; what a real phone alone shows is named in the PR for the tester.
- CLC6 (S) after all: close-out, by the architect: the `calls-*.md` files corrected, `workspace/calls-comforts.md` written, this plan and its two parts files deleted.

Related: docs/memory/plans/call-comforts-before.md, docs/memory/plans/call-comforts-during.md, docs/memory/plans/call-ring-everywhere.md
