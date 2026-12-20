---
name: decisions-made-product-269
description: Decisions made, product part 269 (2026-12-20): Delete on a part a system widget cannot do without offers to delete the widget; a selected part's panel reaches the widget's options, kept apart
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## What does Delete do on a part its system widget cannot do without? (owner, 2026-12-20, agent channel message 4724)
- Before: Delete on a main loop area or on the Data widget's "Data view" part ended in a toast that the part cannot be deleted. The widget is deleted from its outer box, which nothing said; the test specialist read it as "a Data widget can never be removed" (message 4721).
- Owner: "loop alanıyla birlikte silinmek istediğinde de widgeti kaldırmak ister misiniz sorusu sorabilir".
- So: Delete on such a part asks whether the whole widget is to be deleted from the page; the part alone stays undeletable (`designer/bound-section-part-canvas.md`).

## Where are a system widget's options while one of its parts is selected? (owner, 2026-12-20, the same message)
- Before: the widget's options showed only with its outer box selected; a click on the canvas lands on a part. Only the comments widget and the custom form had a button from a part to the widget's settings.
- Owner: "widget içindeki … içerikleri seçiliyken … widgetin option ları da panelde görünürse iyi olur … o parçanın ayarları ile karışmamalı".
- So: from a selected part the panel reaches the widget's options, for every system widget, and the two sets of options are never drawn mixed.

## What is the architect's, not his?
- Architect (2026-12-20): how each is built is the plan `plans/widget-options-beside-part.md`: the confirm and where it is not asked (WB1, issue #17193); a two-button switch under the identity row that shows either the part's options or the widget's and remembers the part (WB2).

## Is it built?
- Not yet (2026-12-20).

Related: docs/memory/plans/widget-options-beside-part.md, docs/memory/designer/bound-section-part-canvas.md
