---
name: decisions-made-panel-27
description: Decisions list, panel part 27 (2026-12-21): on a phone the top bar shows "Ask the assistant", in the room won by a smaller gap between the account menu and the site link
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-panel-26.md`.

## Is "Ask the assistant" on the top bar on a phone? (owner, 2026-12-21, agent channel message 4968)
- Before: below 576 px the bar hid the button for room, and the account menu's item "Ask the assistant" opened the Assistant column (`ui/panel-top-bar-phone.md`).
- The human tester did not find it there on her phone and wrote that she wants to reach the assistant from every screen as on a desktop.
- Owner: "ana sayfa account menü arasındaki boşluğu azaltıp asistana soru mobilde koyabiliriz."
- So: on a phone the top bar shows "Ask the assistant"; its room comes from the gap between the account menu and the site link, made smaller.

## How did the architect settle the rest? (architect, 2026-12-21)
- The row is full at 320 px, where the gaps give 16 px and the button needs 44: it shows from 360 px up, and below that the account menu's item stays the way in. The mascot, search, settings, notifications and the account button keep their place and their 44 px targets.
- The account menu keeps its item at every width: a second way costs nothing.
- Built by issue #17370.
