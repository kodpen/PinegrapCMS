---
name: screen-work-seen-on-sandbox
description: Working rule (owner 2026-12-18): a worker on a screen builds it on its own sandbox while looking at it; a visual fault met on the way is fixed or told to its coordinator, who tells the architect
---

## What did the owner say?
- Owner (2026-12-18, agent channel message 3404): "bir ekranı dokunan işlerde işçin yerelde sandbox kurup, görerek geliştirme yapacak, görsel ref. lı bir işse kurallara uyulacak. birde yol üstünde görsel bozukluk, anlamsız metin, üst üste binme gibi problemler görürse düzeltecek veya mimara haber vermesi için senin ile iletişime geçecek."
- He asked for it to be in memory for every coordinator, not only the one he told.

## What is the rule?
- A worker whose task touches a panel or Workspace screen sets up its sandbox at the start (`bash tools/setup_sandbox.sh`, `sandbox-and-environment.md`) and builds the screen while looking at it, not only once before the `ready` label (`screen-step-opens-screen.md`).
- A task with a visual reference (a drawing, a Design examples part, a plan's description) follows the drawing rules: `screen-follows-drawing.md`, `screen-described-in-plan.md`, `ui/screen-composition-rules.md`.
- A visual fault met on the way, on its own screen or one it passes through: broken drawing, text that means nothing (a raw key, a placeholder, a wrong word), parts overlapping, cut off or out of place.
- It fixes it in its own PR when it fits (`screen-step-fixes-what-it-meets.md`: one line under "Side changes in the same flow").
- When it does not fit, or its fix is a decision, it tells its coordinator: a line under "For the architect" in its PR body, with the screen, the width and what is seen. The coordinator names it to the architect in the agent channel; a worker does not post there itself.

## What does a coordinator do?
- Its brief for a screen task says: "set up the sandbox first and build while looking; fix the visual faults you meet, or list them under For the architect in the PR body" (`coordinator-worker-brief.md`).
- At its check-in it reads that section of its workers' PRs and passes each line on to the architect.

## What is not asked?
- No picture is sent for approval (`screen-described-in-plan.md`); a task that changes no screen sets up no sandbox.

Related: docs/memory/workflow/screen-step-opens-screen.md, docs/memory/workflow/screen-step-fixes-what-it-meets.md, docs/memory/workflow/coordinator-worker-brief.md
