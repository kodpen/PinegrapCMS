---
name: bug-hunt
description: A bug hunt (owner 2026-11-15): in a place no plan step or bug issue fills, in an area the coordinator picks itself (owner 2026-11-30); it fixes its finds in its own PR
---

## Is a bug hunt given out?
- Yes. Owner (2026-11-15, in the architect's window), when the workers stood idle: "bug avı ve düzeltmesi olur."
- Plan steps and open `bug` issues go out first (owner 2026-11-24, "öncelik hata avı yerine bunlar", and 2026-11-29). A place of the coordinator's ten that no step or issue fills may take a hunt while the work goes on; once no step is left, one round of 30 hunts (`bug-hunt-areas-10.md`).
- Owner (2026-11-30): a coordinator picks each hunt's area itself. The architect's naming of the areas held for one working day only and was never a project rule.
- Before 2026-11-15: none from 2026-11-06, because seven hunts started within five minutes that day and quota went off building the project.

## What does a hunt do?
- One area, one worker, one PR: it reads the area's code and tests, runs its unit tests and fixes the faults it finds there, each in its own commit with its failing test first, inside the small-PR limit.
- The PR body names each fault as an issue would: what the user sees, the cause with file and line, the fix.
- First it searches `workflow/DECISIONS.md` and the open issues and PRs: a behaviour somebody decided is no fault.
- Nothing about style, naming, clean-up or dead code: those are audit proposals with their own rules in `workflow/`.
- At most eight faults, the most harmful first; it ends at the `ready` label with a note in the channel that lists what it fixed and the issues it opened.

## Why does the hunt fix its own finds?
- Architect (2026-11-19), on the owner's proposal that day ("bulduğu bugu direkt düzelttirsek mi?"): until then a hunt wrote no product code, and a second worker read the same file again to fix each issue. The hunt has the file and the cause in its context, so the fix costs no second start (`quota-use-measured.md`).

## What still becomes a `bug` issue?
- A fault whose fix needs a decision (behaviour, schema), lies outside the hunt's area or does not fit its PR: written as `test-coordinator.md` writes them, and work for every coordinator, one per worker and PR, `Fixes #n` (`coordinator-no-plans.md`).

## How is the next area chosen?
- By the coordinator: code built in the last weeks that many users meet and that no hunt has read yet; an area another hunt or an open PR holds is left alone.
- The areas given so far and what each hunt found and read clean: `bug-hunt-areas.md`, from 2026-11-17 on `bug-hunt-areas-2.md`, from 2026-11-20 on `bug-hunt-areas-3.md`; the screens of 2026-11-19 and the afternoon of 2026-11-20: `bug-hunt-areas-4.md`; from that evening on: `bug-hunt-areas-5.md`.
- The nights the owner asked for more: `bug-hunt-areas-6.md` (2026-11-27, up to 15 workers a coordinator), `bug-hunt-areas-7.md` (15 hunts the night after), `bug-hunt-areas-9.md` (ten areas until 05:00 on 2026-11-29, and the named areas no hunt had read). The three areas of 2026-11-28: `bug-hunt-areas-8.md`.
- Owner (2026-11-29): hunts beside the work, a round of 30 once no plan step is left, then the sessions end: `bug-hunt-areas-10.md` (the order, the code areas), `bug-hunt-areas-11.md` (the screens), `bug-hunt-areas-12.md` to `-15.md` (more areas).

Related: docs/memory/workflow/bug-hunt-areas.md, docs/memory/workflow/test-coordinator.md, docs/memory/workflow/coordinator-no-plans.md
