---
name: decisions-made-workspace-59
description: Decisions made, workspace part 59 (2026-12-05): the timeline's switch, shown wide and hidden on a phone at first; a conversation whole on the screen fills the rail with no window
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-58.md`.
- Both entries are drawn: boards 5 and 6 of the channel drawing (`workspace/workspace-channel-drawing-rail.md`). Built by #13438 (issue #13399).

## Can a person hide the timeline? (owner, 2026-12-05, agent channel poll 45, message 529)
- Owner, on the finished channel drawing: "timeline kapalı gelse de isteyen mi açsaydı acaba? scrollbar ile timeline arasında geçişi sağlayacak bir minik düğmeyle?"
- Asked with board 5. His answer: "Olsun: geniş ekranda açık, telefonda kapalı gelsin". Not chosen: hidden everywhere at first; no switch.
- Decided: a small button shows or hides the rail; hidden, the conversation scrolls with the browser's own scrollbar. The first time the rail comes shown on a wide screen and hidden on a phone.
- On a phone the thin rail of part 57 is what the person sees after switching it on.

## What does the rail draw when the whole conversation is on the screen? (owner, 2026-12-05, agent channel poll 46, message 542)
- Owner, with his answer to poll 45: "ufak bir timeline düzeltmesi olsun, tüm içerik ekrandaysa timeline içerikleri de ekrana yayılsın ve kaydırıcı gizlensin veya tam ekran olsun".
- Asked with board 6. His answer: "Kesinleşsin: pencere çizilmesin". Not chosen: the window drawn over the whole rail.
- Decided: while nothing is left to scroll, the strip spreads over the whole rail and the window is not drawn. Longer than the screen, the rail is as before.

## What are the architect's readings, not his words?
- The choice is kept in the browser for every channel, with no setting and no schema; where none is kept the width decides.
- Where the button stands: the third button at the rail's foot when shown, alone at the conversation's bottom right corner when hidden, finger-size at that corner on a phone.
- With the whole conversation on the screen both zoom buttons are dimmed and the kept zoom is left as it is.

## What does it change for running sites?
- After the update a phone shows no rail until the person switches it on; a wide screen is as before, with one more button. No setting, no schema, no label but the button's two titles.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-channel-drawing-rail.md, docs/memory/workflow/decisions-made-workspace-57.md
