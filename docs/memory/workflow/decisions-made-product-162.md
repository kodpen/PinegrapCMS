---
name: decisions-made-product-162
description: Decisions made, product part 162 (2026-12-04): no year-long map; the open plans are finished before the launch, the Board plan keeps every step, the rest follows the launch
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-161.md`.

## Is next year's work laid out as a map of four quarters? (owner, 2026-12-04, agent channel poll 33, message 449)
- How it came up: the owner asked in the agent channel whether the product is still needed in 2027 and whether its direction is right ("gelecek yıl haritasını bu yolda ilerletmeliyiz").
- The architect's answer: the direction is right (API, MCP, the agent guide, the agent channel, the storefront API's design); two things to correct: nothing released since 2026.4.10 (2026-10-16), too many fronts at once. A third, that proof came only from sandboxes, was wrong: 2026.11.0 was tried on real sites many times (`decisions-made-product-203.md`).
- The question, with the ways offered: a map of four quarters. A: release and harden first, then selling through agents, then the agent working inside the product, then outside Turkey; B: outside Turkey second; C: the same order with no date for the release. The architect also proposed to slow new templates, steps BD10 to BD12 of the Board plan, new form field kinds and full Office fidelity.
- Owner (2026-12-04): "Yol haritası çok uzun olmuş bunları ocak ayına kadar bitiririz. Çok ajanlı çalışıyoruz. Mevcut planları bitirelim, trello benzeri yapı birkaç günlük iş bizi yormaz onları çıkarma lansman sonrası kalan işlere gireriz".
- Decided:
  - No map by quarters. The plans open today are finished first; the owner expects them done by January 2027.
  - No plan and no step is slowed or taken out for the map's sake. Plan `workspace-board-depth` keeps every step, BD10 to BD12 too: it is a few days' work with many agents.
  - After the launch comes what is left: the work that already waits for the release of 2026.11.0, and what is then asked.
- Reason: the work is done by many agents at once, so a year is too long a measure for it.
- Not changed: design template plans stay paused (`workflow/coordinator-no-plans.md`); the plans that wait for the release keep waiting for it (`plans/integrations-census-order.md`, `plans/storefront-api-agentic-commerce.md`, `plans/addon-hook-system-steps.md`); the next version number and the release's day are the owner's.

## What does a session do with it?
- A coordinator gives out the open plans' steps as before; nothing is held back as "for a later quarter".
- The architect writes no roadmap file and proposes no slowing of an open plan again without a new reason.
- The corrections were not decided on: they are the architect's reading, not a rule.

Related: docs/memory/workflow/decisions-made-product-161.md, docs/memory/workspace/workspace-board-overview.md, docs/memory/release/release-status.md
