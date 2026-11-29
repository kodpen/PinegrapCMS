---
name: prototype-widget-in-page
description: The Prototype view draws a system widget placed by one frame as part of that frame (PM4): its links and setting pages are the frame's rows, the Links tab's widget group, View › "Shared parts"
---

## When is a system widget no box?
- `design()`: a shared entry with a widget kind placed by one frame (one page, twice there too, or one shared part) is left out of `shared` and goes to that frame's `widgets` (id, name, kind, loaded, hotspots, reaches, urls, shared). Placed by two frames or more, or inside another such widget, it stays a box. Plan prototype-modern, step PM4: a 37-page design drew 91 boxes, 44 of them widgets placed on one page.
- Its numeric `reaches` are added to `request.page_ids`; a saved `proto` place `s<id>` of it is ignored, never deleted (K6).

## What are its rows?
- `mark()` marks the widget's hotspots and each page it leads to as a link kept by that id (`markBound()`), labelled by the page's name, else the id. `rowsOf()` adds, after the frame's own, the widget's links and then one row per setting page (source `widget`, read-only: `drawable()` refuses it); each carries `part` (the widget's id) and `widget` (its name).
- `layout()` turns a setting row whose page is a tab's frame (page id or `tab:<key>`) into a `tab` row with an arrow, whatever tabs `mark()` had; a gone page stays broken and gets no chip. `rowLabel()` writes "Widget › label".
- A layout frame's `widgets` is `{ id, name, kind }`; its `urls` take the widgets' fields; its `parts` leave out widgets without a frame but keep the parts inside them.
- Everything reading rows counts them for the frame: the counts, `tabCounts()`, `canvasMarks()` (its `sharedId` is the widget's), `brokenOf()`, `problemsOf()` (a widget's kind is placed on its page and on the pages placing its part), `focusOf()`, search, `pathOf()`.
- `picRects()` and `picFoot()` read a widget row's marker as `s<id>:<node>`; the server draws a widget in the picture without markers, so its links mostly leave from the frame's foot.
- `linkSpot()` keeps `part`; `backTo()` finds the frame holding a widget for a spot `s:<id>` (the editor's selection in it), a placed widget itself as its first setting row.

## What does the view do with them?
- Drawing from a widget's link writes into the widget's entry (`_sdProtoConnect()`: `row.part`), marked edited as any shared component; only the page's live warning applies, not "changes everywhere" (K3), unless the frame is a shared part.
- The Links tab: "Outgoing · N" the frame's own, then "From this page's widgets · N" ("From this part's widgets" on a shared part). A setting row has the quiet link "Change in the widget's settings" (`_sdProtoOpenRow()`: the tab opened, the widget's element selected by `_sdProtoWidgetRef()`), no target menu, no drag.

## What does View › "Shared parts" do?
- A switch kept in this browser (`pg_proto_shared`, on unless '0'). Off, `layout()` gets `sharedOff` (no column) and the map draws `withoutShared()` (no shared frame, its arrows, the chips only they lead to, its heading). The status's link count and `problemsOf()` read the whole layout; choosing a shared part's problem turns the switch on (`_sdProtoShowFrame()`).

## How is it checked?
- `tests/proto_hotspots_test.php`: `test_proto_hotspots_widget_part_of_its_frame` (once on a page, on two pages, once inside a shared part) and `_view_widget_part_of_its_frame`.

Related: docs/memory/designer/prototype-hotspots.md, docs/memory/designer/prototype-problems.md, docs/memory/designer/prototype-list.md
