---
name: bug-hunt
description: A bug hunt (owner 2026-11-15): in a place no plan step or bug issue fills, in an area the coordinator picks itself (owner 2026-11-30); fixes in its own PR, facts in the topic folder
---

## Is a bug hunt given out?
- Yes. Owner (2026-11-15, in the architect's window), when the workers stood idle: "bug avı ve düzeltmesi olur."
- Plan steps and open `bug` issues go out first (owner 2026-11-24, "öncelik hata avı yerine bunlar", and 2026-11-29). A place of the coordinator's ten that no step or issue fills may take a hunt while the work goes on.
- Owner (2026-11-29): once `php tools/free_work.php` lists no step and none runs, one round of 30 hunts, screens first, then the sessions end.
- Owner (2026-11-30): a coordinator picks each hunt's area itself. The architect's naming of the areas held for one working day only and was never a project rule.

## What does a hunt do?
- One area, one worker, one PR titled `[iş] Bug hunt — <area>`: it reads the area's code and tests, runs its unit tests and fixes the faults it finds there, each in its own commit with its failing test first, inside the small-PR limit.
- First it searches `workflow/DECISIONS.md` and the open issues and PRs: a behaviour somebody decided is no fault.
- Nothing about style, naming, clean-up or dead code: those are audit proposals with their own rules in `workflow/`.
- At most eight faults, the most harmful first; it ends at the `ready` label with a note in the channel that lists what it fixed and the issues it opened.

## What does a hunt of a screen do?
- The same with a screen as its area: it opens the screen on a sandbox (`screen-step-opens-screen.md`) at 1,440 and 390 px, light and dark, first in the states nobody drew: nothing at all, all read, a row of every kind, the longest name, a failed save.
- It holds the screen against its drawing (a built screen's is read from git: `drawing-leaves-repo.md`), else the plan's words in memory, `ui/screen-composition-rules.md` and the Design examples screen. A fault is what a user sees or cannot do; taste is none.
- It fixes its finds in its own PR (`screen-step-fixes-what-it-meets.md`); the PR's "Screen check" names the widths and states.

## Where does a hunt write what it found?
- In its PR body, as an issue would: what the user sees, the cause with file and line, the fix; then what it read clean, so the next hunt of the area skips it.
- A fix that changes what a topic file says corrects that file, as any PR does; an area no topic file covers gets `<folder>/<area>-hunt.md` in its topic folder (what was fixed, what read clean, what was left). Never a record in `workflow/`.
- 2026-12-11 (owner's clean-up): the 904 records in `workflow/` were removed; the 248 whose facts no other memory file held moved to their topic folders as `<area>-hunt.md`.
- A fault of access is never described on GitHub: `access-findings-off-github.md`.
- Areas already hunted: `git log origin/development --format='%ad %s' --date=short | grep -i 'bug hunt'`.

## Why does the hunt fix its own finds?
- Architect (2026-11-19), on the owner's proposal that day ("bulduğu bugu direkt düzelttirsek mi?"): until then a hunt wrote no product code, and a second worker read the same file again to fix each issue. The hunt has the file and the cause in its context, so the fix costs no second start (`quota-use-measured.md`).

## What still becomes a `bug` issue?
- A fault whose fix needs a decision (behaviour, schema), lies outside the hunt's area or does not fit its PR: written as `test-coordinator.md` writes them, and work for every coordinator, one per worker and PR, `Fixes #n` (`coordinator-no-plans.md`).

## How is the next area chosen?
- By the coordinator: code built in the last weeks that many users meet and that no hunt has read yet (the `git log` above); an area another hunt or an open PR holds is left alone.

Related: docs/memory/workflow/test-coordinator.md, docs/memory/workflow/coordinator-no-plans.md, docs/memory/workflow/logic-walk.md
