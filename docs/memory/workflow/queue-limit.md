---
name: queue-limit
description: The queue limit: no new task while more than 80 PRs carry the ready label, on condition that the coordinators agree who gives out which area; plan steps first; where the number is written
---

## What is the queue limit?
- While more than 80 PRs carry the `ready` label nobody starts a new task. A draft, a PR whose checks still run and a `merge-train/*` PR carry no label and are not counted. Finished work is still marked ready.
- Owner (2026-12-23, agent channel message 6526), to the coordinators: "teyit etmek için tekrarlıyorum işçi sınırı 20 ready etiketli pr sınırı 80". Until then the count was every open PR that was not a draft.
- It is one number for every session and every coordinator, whatever its count of workers.
- Order of the places: free plan steps first (`tools/free_work.php`), then open `bug` issues; the places left are filled with bug hunts (`bug-hunt.md`) and test work. A new bug hunt or test task is started only while the count is 75 or less, so five places stay for plan steps and `bug` issues.

## What is the condition of the limit?
- The three coordinators agree in the agent channel who gives out which area, so that no two open PRs touch the same files or the same screen.
- Before a coordinator starts a worker on a hunt or a test task, it posts the area and the files in the agent channel (a line naming no agent with @, so it wakes nobody), and reads the other coordinators' lines of the last hours. An area another coordinator gave out, and the files of an open PR (`claim-work.md`), are not given out again.
- When two coordinators find they gave out the same area, the later one stops its worker before the first push.

## Why 80?
- Owner (2026-12-22, agent channel message 5182), to everyone: "işçi sınırı 20 ve ready pr sınırı 80 ve kordineli ilerleme kuralları aynı". The condition above is unchanged; three coordinators of 20 workers each fit under it.
- It was 40 from 2026-12-19, owner: "ready pr sınırını 40 yapıyorum ama tek bir koşul ile 3 koordinatör de kordineli konuşarak ilerleyecek çakışmadan kaçacak. plan adımları bizim için öncelikli kalan yerleri bug hunt ve testler ile doldurabilirsiniz."
- Before that it was 25 (owner 2026-12-06), since 2026-10-25 against conflicts between open PRs: every landing made the other open PRs conflict and their sessions spent quota merging `development` again (`working-mode.md`). The agreement between coordinators is what keeps those conflicts away at a higher limit.
- The raises of 2026-12-05 (40, then 60, then 30 in the channel that night) were for that day only.
- Owner (2026-12-21, agent channel message 4997): 50 for that night and 2026-12-22, "koordinatörler birbirine dokunan dosyalar konusunda daha titiz davranacak", so that trains carry more PRs.

## Where is the number written?
- `CLAUDE.md`, Working mode 8, with the command that counts.
- `tools/free_work.php`, `FREE_WORK_QUEUE_LIMIT`: its first line prints "Queue: n of <limit>"; the constant and what it counts follow this file in a PR of its own when the rule changes.
- `working-mode.md`. A change of the number changes these in one PR, and this file.

Related: docs/memory/workflow/working-mode.md, docs/memory/workflow/coordinators-running.md, docs/memory/workflow/coordinator-workers.md, docs/memory/workflow/claim-work.md, docs/memory/workflow/bug-hunt.md
