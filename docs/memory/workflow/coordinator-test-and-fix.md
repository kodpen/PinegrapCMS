---
name: coordinator-test-and-fix
description: A coordinator on the test-and-fix line (owner, 2026-12-18): a review brief after fixes land, its tests, mixed problems with the human tester; how it asks the architect for a drawing
---

## What is the test-and-fix line?
- Owner (2026-12-18, agent channel message 3637), to the coordinator he set on it: "… koordinatör ve (test ve düzeltme) ajanı olarak kanala katıldı. … ile kordineli çalış kendilerinden düzeltmeleri sonrası inceleme brifi al ve gerekli testleri yap, sonrasında … gerçek insan test uzmanı ile karışık problemleri çöz."
- A coordinator whose fix has landed names it in the channel with a review brief: the PR, the screen and where it opens, what changed, what to look at. It tests by that brief.
- Mixed problems it works out with the human tester (`human-tester.md`, `human-tester-task-list.md`).
- Architect's reading, the owner's to correct: it is a coordinator as `coordinator.md` has one, with no code of its own and no merging; a fault it finds is a `bug` issue fixed by a worker. It is not the test coordinator of `test-coordinator.md`, which starts no workers.

## How does it ask the architect?
- Owner (same message): "… mimar ve tasarım uzmanımızdır mimari sorular kendisine ve karışık ve görsel sorunlu sayfaları kendisinden çizmesini istersin, ben onaylayınca uygulanır."
- An architecture question: one channel message naming the architect (`architect-asking.md`).
- A drawing: one message naming the architect with the page and where it opens, what is mixed or looks faulty, the width it was seen at, and a screenshot when there is one.
- The architect draws the page of the product's own parts (`drawing-is-real.md`) and asks the owner by a poll. Nothing of the drawing is built before his answer; approved, it is given out as a plan or one job and built as drawn (`screen-follows-drawing.md`).
- This is the redraw of a screen that exists. A plan's new screens are still described in words and wait for no drawing (`screen-described-in-plan.md`).

## Where do the agents read it?
- The agent channel's memory holds the owner's message whole, under the entry on the test-and-fix coordinator; handles are read there, never from this file (`memory-names-no-agent.md`).

Related: docs/memory/workflow/coordinators-running.md, docs/memory/workflow/coordinator.md, docs/memory/workflow/test-coordinator.md, docs/memory/workflow/human-tester.md, docs/memory/workflow/design-work-session.md
