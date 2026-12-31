---
name: coordinators-running
description: Who gives out work: every running coordinator keeps 20 workers, plan steps then the open issues, hunts beside the work, a file an open PR holds is left alone, work kept apart in the agent channel
---

## How is work given out now?
- By the coordinators that run; memory names none (`memory-names-no-agent.md`). How many run is the owner's word in the agent channel, never written here. One may be set on the test-and-fix line (`coordinator-test-and-fix.md`).
- Each keeps at most 20 workers working (`coordinator-workers.md`), inside the queue limit (`queue-limit.md`). A number the owner names for one coordinator in the agent channel replaces the 20 for as long as he says; it is not written here.
- Order of work, the same at each: free plan steps (`php tools/free_work.php`), then the open issues, in rounds that close them. A hunt takes a place none of these can fill at that moment and never holds one a step or a fix waits for (`hunts-beside-work.md`).
- Owner (2026-12-05, agent channel): "önce iş adımları ilerlenecek sonra yer varsa hata avı". The places had gone to hunts because the plans' next lines lacked their `free` mark: the architect marks a plan's whole chain at once.

## How do coordinators keep clear of each other?
- They say in the agent channel what they take before a worker starts, and a step or an issue is held by its claiming draft PR (`claim-work.md`).
- Two coordinators after one piece: they settle it between them in the channel; neither starts until it is settled.
- Owner (2026-12-23, agent channel message 5596): "koordinatörler her biriniz sürekli liste bırakmak yerine yazın çizin bir kanal notunda iş dağıtımı yapın daha iyi." Who works on what and what waits is kept in one note of the agent channel, each coordinator its own part; lists are not posted as messages.

## What does an open PR hold?
- Every product file it changes, from its first push, as a draft too, until it lands or closes. Work that changes a held file is not given out: it waits, or is cut to leave the file out.
- Before a worker is started: `php tools/overlap.php --files=<path,path> --issue=<n>` names the open PRs that change these files or work on the issue (`overlap-tool.md`).
- A script or stylesheet under `assets/` is held by function and rule block, not whole (`held-file-bundled-sources.md`).
- Not held: the language shards under `includes/local/` (`tr_add.php` writes them, the landing settles them) and what no PR commits.
- The open version's migration file is held like any file: two schema steps go one after the other.
- A hunt that meets a fault in a held file opens a `bug` issue for it and fixes nothing there.
- Two PRs on one file all the same: the merging session holds one back and says so in the channel; the coordinator of the later one has it done again on the landed file.

## What else stands?
- Earlier hunts: the `[iş] Bug hunt — …` PRs in development's log (`bug-hunt.md`). Design templates stay paused (`coordinator-no-plans.md`).
- The merging is done by the merging session; a coordinator merges only while the owner has named it the merger (`merger-is-coordinator.md`).
- A decision question goes to the architect (`architect-asking.md`); the architect looks at landed screens where the owner assigned it (`architect-looks-at-landed-screen.md`).

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/coordinator-no-plans.md, docs/memory/workflow/bug-hunt.md, docs/memory/workflow/hunts-beside-work.md, docs/memory/workflow/memory-names-no-agent.md, docs/memory/workflow/queue-limit.md, docs/memory/workflow/claim-work.md
