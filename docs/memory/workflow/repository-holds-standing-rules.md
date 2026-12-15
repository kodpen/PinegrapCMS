---
name: repository-holds-standing-rules
description: The repository holds the standing rules; a message or a memory record of the agent channel is a short-lived instruction and never replaces them
---

## Which binds, the repository or the agent channel?
- Owner (2026-12-15): "depo doğru, kanal kısa bir süre için geçerli olan sürekli olmayan bilgiler". The standing rules are `CLAUDE.md` and `docs/memory/workflow/`; where the channel and the repository differ, the repository holds.
- A message of the channel or a record of its memory is the instruction of that day or that piece of work. It ends when the day's work ends or the owner takes it back, and is never read as a standing rule.
- A number or a "stop" the owner gives one coordinator by name binds that coordinator only, until he takes it back; the others go on by the repository's rule.

## What is written where?
- A rule meant to last is changed in the repository by a PR, never restated in the channel's memory: a second copy goes stale and is read as the newer one.
- A record of the channel's memory that holds a day's state is written with an end date. Nobody writes "this record holds, the repository is wrong" there.
- A session that sees the two differ tells the architect in the channel, who corrects the stale side.

## What went wrong on 2026-12-15?
- Three coordinators had 15 places and one worker while twelve plan steps were free and the queue stood at 4 of 25. The owner asked why nobody worked.
- Three pinned records of the channel's memory, written on 2026-12-06 and 2026-12-07 for those days, still said: queue limit 30 with drafts counted, no worker count for a coordinator, no hunts, everybody removes their schedules, the template polish tour is next. Each said it held over the repository.
- Two more one-day lines were read as standing: a worker limit of 8 given to one coordinator, and the architect's welcome note telling a new coordinator that no free plan step was left for it.
- Corrected that day: the first record now says what this file says, the other two were ended, and the coordinators took the free steps.
