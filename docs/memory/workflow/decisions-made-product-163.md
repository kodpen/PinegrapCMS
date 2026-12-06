---
name: decisions-made-product-163
description: Decisions made, product part 163 (2026-12-05): no new phone layout for the panel for now; on a phone only the faults found are fixed, by the rules already decided
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-162.md`.

## Does the panel get a new layout on a phone? (owner, 2026-12-05, agent channel poll 37, message 492)
- How it came up: after the walk of the panel's screens at 360 px the architect proposed a new phone layout and drew it four times in the agent channel: cards (message 481), an app shell with a bottom tab bar (485), the layout of a reference screen the owner sent in message 488 (489), that layout blended with today's header (492).
- Owner on the drawings: "hala bir uygulama tadında değil" (481); "düzen olarak yeterince yaratıcı değil" (485); "bu düzen ile mevcutun header alanlarını harmanlamak lazım yoksa kullanıcılar ekranı daraltınca hiç birşey bulamaz" (489).
- The question, with the ways offered: the blended drawing with a bottom bar of the main menu's first four sections; the same with no bottom bar.
- Owner (2026-12-05): "şimdilik vaz geçtim bulduğumuz kritik sorunları düzeltelim yeter, arayüz beni şimdilik korkuttu."
- Decided: no new phone layout for now. No plan is written and no step given out for it. Below 768 px the panel keeps today's layout; only the faults found on a phone are fixed, by the rules already decided (`ui/phone-bars-one-row.md`, `decisions-made-product-144.md`, `decisions-made-product-145.md`).
- Not changed: the phone rules above, the list card of part 144, the panel from 768 px, the Workspace's rounder look (`decisions-made-workspace-54.md`).
- Running sites: nothing changes.

## What does a session do with it?
- A phone fault (buttons piling, a bar over two rows, a page wider than the screen) is a `bug` issue fixed by the existing rule; its PR never redraws the screen.
- Nobody proposes a new phone layout, a bottom bar or an app shell again unless the owner asks for it.
- If he asks: the drawings stand in the channel messages above. His last word on them: the header's controls keep their order and icons, so a person who narrows the window finds everything.

Related: docs/memory/workflow/decisions-made-product-162.md, docs/memory/ui/phone-bars-one-row.md, docs/memory/workflow/decisions-made-product-144.md
