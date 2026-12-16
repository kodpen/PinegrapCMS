---
name: call-comforts-before
description: Plan call-comforts, steps CLC1 to CLC3: the caller's ringback and endings, busy, quiet hours, Call back, calling from a person's card and the lists, In a call shown to colleagues
---

## The caller's side (CLC1)
- While a call of two rings, the caller hears a ringback tone made in the browser as the ring's tones are (no sound file), under the same sound switch, and the window reads "Calling {name}…". Hang up cancels, as today.
- Where the person was not seen at the Workspace lately (`ws_seen_recently()`), a quiet line under it: "{name} is not at the Workspace now. Their devices were notified."
- Each ending has its sentence: "{name} declined the call.", "{name} did not answer.", "{name} is in another call.", and after the caller's own Hang up nothing.
- Busy: when the person rung is live in another call, the server answers the start with busy: the caller reads the sentence at once and the call ends without its 45 s; the person rung gets the missed call's line and notice (CRE1) and, in their call window, a quiet "{name} called you". The busy person's call is never interrupted and nothing rings.
- Quiet hours: inside the person's quiet hours no card and no tone show on any of their screens; the call rings out on the caller's side and ends as "did not answer"; the missed call's notice waits for the hours' end, as CRE1 says. The caller is not told why.
- The channel's lines keep their words (`workspace/calls-lines.md`); a busy call writes the missed line.

## Call back, and calling from a person (CLC2)
- A missed or declined call offers "Call back" to the person who was called: a small filled button on the row of the bell and the inbox, and on the conversation's missed or declined line. The caller sees "Call again" on that line. Both start a call of the same kind in that conversation.
- The line's button is drawn from the call the line belongs to; if a line cannot be tied to its call without a column, the step asks before adding one.
- Voice call and Video call, as the head's two `pg-icon-button`s, also sit on: a person's card (beside Message), a row's "⋯" menu in the Direct messages list, and a person's row on People.
- From a card or People the click opens the direct conversation with that person, making it as Message does, and starts the call there. The buttons show only where the head would show them: calls on, the person on the team, not oneself, not an agent or a guest.

## "In a call" (CLC3)
- A person live in a call shows "In a call" to colleagues wherever their own status shows: a member's row, the person's card, a direct message's head and its list row. It is read from the call's members, never stored, and never changes the status the person set (`workspace/person-status.md`); with both, "In a call" comes first.
- The Site API's person card and the agents' "People" block say it the same way.
- No word of whom the person is in a call with.

Related: docs/memory/plans/call-comforts.md
