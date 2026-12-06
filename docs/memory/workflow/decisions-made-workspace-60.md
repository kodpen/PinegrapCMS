---
name: decisions-made-workspace-60
description: Decisions made, workspace part 60 (2026-12-05): a browser in one guest room that opens another room's link is asked; the person opens the new one or stays, no link spent unasked
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-59.md`.

## What happens when a browser in one guest room opens another room's link? (owner, 2026-12-05, agent channel poll 53, message 647)
- Found by a bug hunt (#13632): the browser showed the room it was in again; the new room's one-time link stayed unspent, the person could not get in and was not told why. The browser holds one guest session.
- Asked with three ways. Owner: "Sorsun, kişi seçsin".
- Not chosen: "Yeni bağlantı kazansın" (the browser moves to the new room without asking and leaves the old one); "Aynı tarayıcıda birkaç oda" (a session for each room and a switch between rooms on the guest page).
- Decided: the guest page asks. Its text: "You are in another conversation in this browser. If you open this one you leave the other; to go back to it you will need a new link." Two buttons: "Open this conversation" and "Stay in the previous one".
- Open this conversation: the browser leaves the room it was in and the new link is taken. Stay in the previous one: the room it was in opens and the new link stays unspent.
- A browser that opens its own room's link again goes on in its room, as before.

## What does it change for running sites?
- Nothing stored changes: no schema, no setting, the cookie keeps one session. A guest who met the silent return now meets the question.

## What are the architect's readings, not his words?
- "Another room" is read by the guest record: a link of the same `ws_guests` row goes on in the room, a link of another row asks.
- A link that would be refused (used, expired, ended, unknown) asks nothing: the browser goes on in its room, as before.
- The session the browser held is closed on the server when the person opens the new one, so the old cookie value opens nothing.
- The question stands where the guest page shows the line of a refused or ended link, with the two buttons under it.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-guest-request-input.md, docs/memory/workspace/guest-page-content.md
