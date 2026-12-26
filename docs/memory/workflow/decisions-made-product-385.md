---
name: decisions-made-product-385
description: Decisions made, product part 385 (2026-12-26, owner; poll 544): an agent's hourly wake limit typed in its own form; no bridge release, and the update package stays as it is
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-384.md`.

## Who sets how often an agent may be woken in an hour? (owner, 2026-12-26, to the architect)
- Before: the constant `WS_AGENT_HOURLY_MAX`, 30 for every agent (`includes/workspace/agents.php`). In an hour full of applications' messages an agent's messages waited for the hour to have room.
- Owner (2026-12-26): "bu sınırı ayarlarda Asistanlar sekmesi altında ajanlar alanında elle girebilelim. varsayılan 30 kalsın üst sınır 999 olsun".
- Rule: typed by hand in Site Settings › Workspace › Assistants, in the Agents area; default 30, at most 999.
- Architect, told to the owner: a value of each agent, in its own form beside its token limit and its scheduled wake. Why by agent: the brake counts by agent, and one value for all can still be typed into each; a single site value could not be split later.
- Architect: 1 to 999; a value outside it is refused at the save with the field named, by every door that writes an agent. Administrator only, as the rest of that form. The agent's row names the limit where it says how often it was woken.
- What the hour counts stays (`workspace/agent-wake-waits.md`): a person's message always wakes the agent and takes no room.
- The column: `decisions-made-schema-121.md`.

## Does the released version get a bridge release for its updater? (owner, 2026-12-26, to the architect)
- Found by the release trial: the updater of 2026.4.10 holds the whole package in memory. With the package of 2026-12-25 (68.4 MB) 20 of 150 downloads broke at `memory_limit` 128M; the screen said nothing (the bar at 40 %, "Downloading…"); the site stayed whole and a second press went through (confirmed 1, 2026-12-25; nginx, PHP-FPM 8.3).
- The architect named one more way: a small release on the old line whose only change is an updater that streams the download, served first to sites on 2026.4.10.
- Owner (2026-12-26): "ara sürüm gerek yok", then "sorun 2026.11.0 da çözülüyorsa yeterli".
- Rule: no bridge release. The release notes say what to do when the bar stays, and the two ways by hand.

## What does the update package of 2026.11.0 hold, and what are old sites served? (owner, 2026-12-26, agent channel poll 544, message 8825)
- Asked with the measurements of `decisions-made-product-386.md` and four choices. Owner: "Hiçbir şey değişmesin".
- Not chosen: the old sites' file standing still at 2026.11.0 (the architect's recommendation); the vendor's tool changed to reach 64 MB; the sources taken out as well.
- Rule: the package is as the vendor's tool builds it; no file leaves it, the tool is not changed and no step of ours follows it. A site on the released version always receives the newest package.
- Known with it: at 128M some downloads of the old updater break and more will as the package grows; the site stays whole.

Related: docs/memory/workspace/agent-wake-waits.md, docs/memory/platform/update-package-extraction.md, docs/memory/workflow/decisions-made-schema-121.md
