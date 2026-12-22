---
name: decisions-made-product-269
description: Decisions made, product part 269 (2026-12-20): Delete on a required widget part offers to delete the widget; a part's panel reaches the widget's options; one-piece widget parts are opened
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

## Is a system widget's part that is drawn as one placeholder left so? (owner, 2026-12-20, agent channel message 4725)
- Before: the Data widget (#15984) draws its chart or table into one part, "Data view", picked only as a whole; other parts added after the closed blocks were opened (2026-11) were not measured against that work.
- Owner: "her bir parçası overview html ve tıklama yoluyla seçilebilir olmalıydı. şu anda tek parçalık bir yer tutucu mantığıyla orada. bu ve bunun gibi sistem widgetları tespit edilip gerekli düzeltme yapılsın".
- So: such parts are found and opened into elements picked in the Overview tree, in the HTML view and by a click, the Data view first. What stays closed by the earlier decisions stays (`designer/canvas-closed-blocks.md`, product-48 and product-54).

## What is the architect's, not his?
- Architect (2026-12-20): how each is built is the plan `plans/widget-options-beside-part.md`: the confirm and where it is not asked (WB1, issue #17193); a two-button switch under the identity row that shows either the part's options or the widget's and remembers the part (WB2).
- Architect (2026-12-20): the finding and the opening are the plan `plans/widget-parts-selectable.md`: a census first (WS1), then each part by its own step; a saved page keeps its output until it is converted.

## Is it built?
- The question on Delete (#17225) and the switch in the Options panel (`designer/widget-switch-in-options.md`) are. The opening of the one-piece parts is not yet: `plans/widget-parts-selectable.md`.

Related: docs/memory/plans/widget-options-beside-part.md, docs/memory/plans/widget-parts-selectable.md, docs/memory/designer/bound-section-part-canvas.md
