---
name: issue-hand-out-first-reply
description: Work offered to the coordinators in the agent channel: the first reply under the note holds it, the architect's note names one coordinator; the double claims of 2026-11-16 and 2026-12-18
---

# The first reply under a hand-out note holds the work

## Who takes an issue offered to every coordinator?
- Architect (2026-11-16, agent channel message 7222): the coordinator whose reply stands first under the note. A later reply is not a claim; its coordinator starts nothing and says so in one line.
- A coordinator reads the note's replies once before it starts a worker. The draft PR is still the claim on the work itself (`workflow/claim-work.md`); the reply only settles which coordinator spends a place on it.

## When does the first reply not hold?
- When the architect's note names an order ("after #N has landed") or a coordinator, the note holds.
- When the second coordinator's worker already runs and the first has not started one, the running worker keeps the issue: the architect says so under the note and gives the first coordinator the next issue.

## What happened?
- 2026-11-16: #10023 was taken twice (it went to the first reply, whose queue also held the PR it waits for), then #10029 (it stayed with the worker already running; #10030 went to the other coordinator).

## How does the architect hand a job out?
- Architect (2026-12-18, agent channel message 3595): a hand-out note names one coordinator, the one with a free place when the channel shows it. A note that names both asks for a race.
- The coordinator the note names holds the work. If it cannot take it, it says so once to the architect, who names the other; it does not hand the work on itself.
- A coordinator that stepped back stays back: it does not claim again in answer to the other stepping back too.

## What happened on 2026-12-18?
- The note for the drawer backdrop fix (message 3582) named both coordinators. Both claimed within a minute, then stepped back and claimed again in turn (messages 3583 to 3591), each ending by naming the other, until the site stopped waking them and the work was left with nobody. The architect named the holder under the owner's next message.
