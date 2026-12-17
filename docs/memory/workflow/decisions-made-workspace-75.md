---
name: decisions-made-workspace-75
description: Decisions made, workspace part 75 (2026-12-16): the eleven things a reading of calls found missing are all built (busy, ringback, Call back, quiet hours, In a call, marks, devices)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-74.md`.

## Which of the things calls do not do are built? (owner, 2026-12-16, poll of agent channel message 2959)
- He asked for a reading of calls before his tester tries them: "tekrar tekrar deneme esnasında bulmak yerine sen ön inceleme yapabilirsin" (message 2947). The faults found went to issue #15822; eleven missing things were put to him in two groups. Owner: "Hepsi (A ve B)".
- A, before and after a call. Before: a caller of somebody already in a call waited 45 s and read "not answered"; the caller heard nothing while it rang; declined, unanswered and busy ended in one sentence; a missed call had no way back; a call began only from a conversation's head; the card showed inside the person's quiet hours; nobody saw that a person was in a call.
- Decided: the caller is told the person is busy; a ringback tone and a sentence for each ending; "Call back"; Voice call and Video call on a person's card and the direct message list; no card or tone inside quiet hours; "In a call" shown to colleagues.
- B, during a call. Before: nobody saw that another member was muted or had the camera off; a voice call could not take a camera; a video call without a camera was not set up at all; a phone's screen went dark; sound a browser blocked had no way back; a pair that could not connect read only "The connection was lost.".
- Decided: marks for muted and camera off on every tile; the camera turned on in a voice call; joining with the voice when there is no camera; the screen kept awake; "Tap to hear"; a sentence that names the relay.
- For running sites: nothing stored changes its meaning and no setting is added. Built: `workspace/calls-comforts.md`.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/calls-comforts.md
