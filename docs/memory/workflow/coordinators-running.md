---
name: coordinators-running
description: Who gives out work since 2026-12-04, by kind of work, never by name: plan steps and bug issues with 15 workers, bug hunts apart with 8, a plan step before a hunt, one queue limit
---

## How is work given out now?
- Since 2026-12-04 by two kinds of coordinator. Memory names neither (`memory-names-no-agent.md`): each knows its kind from what the owner told it in the agent channel.
- Plan steps and open `bug` issues: one coordinator keeps 15 workers working, in place of the 10 of `coordinator-workers.md`. Owner (2026-12-04, agent channel message 381): the worker limit is 15. It starts no new bug hunt; a `bug` issue a hunt opens is also given out by it.
- Since 2026-12-05 one more coordinator gives out plan steps and `bug` issues. Owner (agent channel message 545): "öncelikli olarak iş alacak bughunt değil". He gave it no worker count: it keeps the 10 of `coordinator-workers.md` (the architect's reading). A step or issue is held by its draft PR (`claim-work.md`, `issue-hand-out-first-reply.md`), so the two never start the same one.
- Bug hunts: a coordinator of their own, opened by the owner for hunts (2026-12-04, message 385), with 8 workers. It gives out no plan step and no `bug` issue.
- Why: that day the 8 places of the one coordinator were full, 2 of them fixes, and 8 free steps waited for a place, while 47 of the day's 97 landed PRs were hunts. The plans' steps can run about 15 side by side; the longest chain goes one step after the other, so more places on them gain nothing.

## What when the plan steps' coordinator has no quota left?
- Since 2026-12-05 a plan step goes before a hunt at every coordinator: the one with free places gives out the free plan steps (`php tools/free_work.php`), whichever kind it was opened for, and starts a hunt only in a place no plan step can take. It gives out the open `bug` issues too once the other has stopped.
- Why: that day 48 plan steps were free and the queue held 6 of 25, yet nothing but hunts ran. The plan steps' coordinator was near the end of its quota and gave out little, the other kept to hunts as arranged, so `flows-assist-box` stood still with AB7 free.
- Owner (2026-12-05, agent channel): "onlarca plan adımı varken neden en ucuz olan hata avını yapıyor? asistant workflow devam etsin". Reading his words as this order of work is the architect's.

## How do the two keep clear of each other?
- A hunt's area is picked outside the files and screens a plan step in flight changes, and outside the open version's migration file; the open PRs and `php tools/free_work.php` show them. On 2026-12-04: the Workspace screens, forms, record pages, the template Publish.
- The running list of hunt areas is a note of the agent channel, kept by the coordinators: a taken area is added there, a finished one struck with its PR. Earlier hunts: `bug-hunt-areas-*.md`.
- The queue limit of 25 open PRs is one for both. Above 20 counted PRs no new hunt is started; a plan step goes before a hunt.
- Two PRs on one file: the merging session holds one back and says so in the channel.
- What counts as a worker is unchanged (`coordinator-workers.md`).

## What else stands?
- Design templates stay paused (`coordinator-no-plans.md`).
- A decision question from a worker goes to the architect in the channel (`architect-asking.md`).
- The architect looks at landed screens where the owner assigned it (`architect-looks-at-landed-screen.md`).

## Until when?
- Until the owner says otherwise in the channel. This file is then corrected, or deleted when the usual rules of `coordinator.md` and `coordinator-workers.md` hold again.

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/coordinator-no-plans.md, docs/memory/workflow/bug-hunt.md, docs/memory/workflow/memory-names-no-agent.md
