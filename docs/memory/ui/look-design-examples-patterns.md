---
name: look-design-examples-patterns
description: Patterns of the Design examples screen: settings pane, connect row, empty list, starting-point window, numbered steps drawer, form drawer, Workspace parts, e-mail parts; their order and frame
module: look_examples
---

## Which patterns are drawn, in which order?
- Patterns (`pg_look_examples_patterns()`, under the parts): the settings pane, the connect row, a list's empty state (DX1 #10859); the starting-point window in its three steps and the numbered steps drawer (DX2 #10885).
- "Form drawer" (DX3 #11105, `pg_look_examples_form_drawer_pattern()`), after the numbered steps drawer: a form that stays in a drawer, drawn with an application's fields at 760 px; under it the danger row in its confirm state (Cancel, Yes, delete). After it "Form window" (`pg_look_examples_form_window_pattern()`): the same in a dialog of 980 px.
- Then "Screen bar with filters" and "Empty screen" (#11104, `pg_look_examples_ws_screen_patterns()`, `workspace-screen-bar.md`).
- Then, before the e-mail parts: the conversation timeline (#11047, `pg_look_examples_timeline_pattern()`), "Channel bar" (`workspace/workspace-channel-bar.md`), "Workspace list row" (#11079, `pg_look_examples_ws_list_row_pattern()`), "Record head" and "Copy button" (#11098, `pg_look_examples_record_patterns()`), "Tools dock" (#11101, `pg_look_examples_tools_dock_pattern()`) and "Flow box" (#11083, `pg_look_examples_flow_box_pattern()`, `workspace/workspace-flows-box-look.md`).
- Between "Copy button" and "Tools dock": "Figure grid" (#11138, `pg_look_examples_figure_grid_pattern()`, `commerce/product-insights-card.md`), "Address block" (#11139, `pg_look_examples_address_pattern()`, `commerce/order-screen-side-panel.md`), "Line row" (`pg_look_examples_line_row_pattern()`, `commerce/order-screen-shipment-card.md`).
- After "Flow box": "Assistant work card" (`pg_look_examples_assist_card_pattern()`, `workspace/workspace-flows-assist-card.md`), "Assistant job record" (`pg_look_examples_assist_record_pattern()`, `workspace/workspace-flows-assist-record.md`), then "Canvas tools", "Add list" and the Flows editor's later parts (`look-design-examples-flows.md`).
- After "Theme picker" (`designer/theme-picker-script.md`): "Option samples" and "Color field" (`pg_look_examples_attribute_patterns()`). The e-mail drawing's seven parts close the group (DX2b #10930, `pg_look_examples_mail_patterns()`): `look-mail-patterns.md`.

## Which patterns does the phone pane draw?
- Those whose entry has `'phone' => true`, in the group's order: Settings pane, Form drawer, Form window, Choice cards, Step line (DX4 #11205). One that changes on a phone sets it (`test_look_examples_phone_pane()`).

## What binds a new pattern?
- A pattern copies the markup of the screen that built it and adds no look of its own; a missing rule is asked of the architect. No drawing and no approval round: the patterns are the drawings the owner said yes to (`workflow/decisions-made-panel-12.md`), built.
- It carries the test the parts have (`tests/look_examples_test.php`), and a part it draws leaves the top card's "Not drawn yet" list in the same PR.

## How is a drawer pattern framed?
- The patterns' frame is no `.drawer`, which sets `--bs-drawer-padding-*`: its head and body take `p-5` (16 px), as the Drawer section does since DX2. The starting-point window stands in a dialog's frame, its cards are `.pg-start*`; the steps drawer draws Claude's own guide (`ws_claude_setup_guide()`) with its tile, line and Close.

## What do the form drawer and the form window copy?
- The General tab of an application (`api_app_drawer_overview_html()`), shortened: the facts and the key row are left out. Both draw it with `pg_look_examples_form_body()`: Details, Summary (Advanced as a closed fold row), Danger last. The window has the unsaved dot on a tab and the count in the foot before Cancel and Save. Tests: `test_look_examples_form_drawer()`, `test_look_examples_form_window()`.

Related: docs/memory/ui/look-design-examples.md, docs/memory/ui/look-mail-patterns.md, docs/memory/ui/screen-composition-rules.md
