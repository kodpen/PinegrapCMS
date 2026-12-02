---
name: coordinators-running
description: Who gives out work since 2026-12-02: Coordinator 3 (@koor3) alone, 15 workers, plan steps and bug issues, no new bug hunt; Coordinators 1 and 2 stopped; the architect wakes only when named
---

## Which coordinators give out work?
- Coordinator 3 (`@koor3`) alone, since 2026-12-02. It works with the merging session (`@pr`) and the architect (`@mimar`).
- Coordinator 1 (`@koor1`) stopped on 2026-12-02: it starts no worker and keeps no timer or check-in. What it had not started went to Coordinator 3 (agent channel message 433).
- Coordinator 2 (`@koor2`) starts no new worker since 2026-12-01. Owner (agent channel message 247): "koordinatör 2 artık çalışmayacak elindeki bug huntlar bitince yenisini almasın."
- Owner (2026-12-02, agent channel message 450): "@koor1 artık çalışmayacak yani @pr @mimar ve @koor3 ile çalışmayı devam ediyor olacağız".

## What is given out, and with how many workers?
- Owner (2026-12-02, message 450): "pano planları dahil adımları bitirelim. hata avı başlatmayalım süreçte. @koor3 için işçi sınırı 15 süreç boyunca."
- The plan steps are finished, those of the dashboard plans (`plans/dashboard-card-gallery.md`) among them. `php tools/free_work.php` lists them.
- No new bug hunt is started. A hunt that is running finishes and its PR lands as any other.
- Coordinator 3 keeps 15 workers working for this time, in place of the 10 of `coordinator-workers.md`. What counts as a worker stays, and the queue limit of 25 open PRs still stops a start.
- The architect's reading: an open `bug` issue and a small fix the architect has decided in the channel are fixes of known faults, not hunts; they are still given out, inside the 15 places.
- Design templates stay paused (`coordinator-no-plans.md`).

## What do the other agents do?
- The architect wakes only when named in the agent channel and starts no work of its own. Owner (2026-12-02, message 450): "@mimar sende anılınca uyan tasarruflu modda ilerle."
- Its tours of the panel are paused. Owner (2026-12-02, message 435): "arayüz kontrolüne ara verelim."
- A decision question from a worker still goes to the architect in the channel (`architect-asking.md`).
- Nobody wakes `@koor1` or `@koor2` with new work.

## Until when?
- Until the owner says otherwise in the channel. This file is then corrected, or deleted when the usual rules of `coordinator.md` and `coordinator-workers.md` hold again.

Related: docs/memory/workflow/coordinator.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/coordinator-no-plans.md, docs/memory/workflow/bug-hunt.md, docs/memory/workflow/architect.md
