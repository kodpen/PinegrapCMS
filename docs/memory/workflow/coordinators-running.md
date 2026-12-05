---
name: coordinators-running
description: Who gives out work since 2026-12-05: three coordinators of one kind, 10 workers each, plan steps then bug issues then hunts, a file held by an open PR is left alone, the architect coordinates
---

## How is work given out now?
- Owner (2026-12-05, agent channel message 606), to the three coordinators: "kordineli aynı dosyaları ilgili pr birleşene kadar ellemeden … kordinesinde çalışın. 10 işçi sınırı ile öncelik plan adımları boş yerler bughunt" (the architect's handle stood where the dots are).
- Three coordinators, all of one kind; memory names none (`memory-names-no-agent.md`). It replaces the two kinds of 2026-12-04 (15 workers on plan steps and `bug` issues, 8 on hunts).
- Each keeps at most 10 workers working (`coordinator-workers.md`). Reading the 10 as each coordinator's, not the three together, is the architect's.
- Order of work, the same at each: free plan steps (`php tools/free_work.php`), then open `bug` issues, then hunts in the places left (`bug-hunt.md`). The `bug` issues between the two are the architect's reading (CLAUDE.md, Working mode 9).
- Why: on 2026-12-05 the queue held 9 open PRs and one chain of plan steps was left, so nearly every place is a `bug` issue or a hunt, and three coordinators picking areas apart would meet in the same files.

## What does an open PR hold?
- Every product file it changes, from its first push, as a draft too, until it lands or is closed. No coordinator gives out work that changes a held file: the step, issue or hunt waits, or is cut so that it leaves the file out.
- Before a worker is started: the open PRs' files (`gh api repos/kodpen/pinegrapcms/pulls/<n>/files`) and the map below. A hunt's area and files are written on the map first.
- Not held: the language shards under `includes/local/` (`tr_add.php` writes them, the landing settles them) and what no PR commits.
- The open version's migration file is held like any file: two schema steps go one after the other.
- A hunt that meets a fault in a held file opens a `bug` issue for it and fixes nothing there.
- Two PRs on one file all the same: the merging session holds one back and says so in the channel; the coordinator of the later one has it done again on the landed file.

## What does the architect coordinate?
- The map: a note of the agent channel, "Çalışma haritası", with the rules in short, the plans with the coordinator of each, and a row per coordinator that the coordinator keeps itself: steps and issues in flight, hunt areas with their files.
- A plan's chain stays with the coordinator whose worker has its step in flight. A step freed anew, or a plan newly opened, is given to a coordinator by the architect in the channel.
- A PR sent back, a screen check missing or a fix asked, returns to the coordinator that gave it out.
- Two coordinators after one piece, or a file nobody can place: they ask the architect in the channel and neither starts until the answer.
- The architect gives out no work itself and starts no worker.

## What else stands?
- The queue limit is one for all, and so is the count above which no new hunt is started: `queue-limit.md` names both.
- Earlier hunts: `bug-hunt-areas-*.md`. Design templates stay paused (`coordinator-no-plans.md`).
- A decision question goes to the architect (`architect-asking.md`); the architect looks at landed screens where the owner assigned it (`architect-looks-at-landed-screen.md`).

## Until when?
- Until the owner says otherwise in the channel. This file is then corrected, or deleted when the usual rules of `coordinator.md` and `coordinator-workers.md` hold again.

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/coordinator-no-plans.md, docs/memory/workflow/bug-hunt.md, docs/memory/workflow/memory-names-no-agent.md, docs/memory/workflow/queue-limit.md
