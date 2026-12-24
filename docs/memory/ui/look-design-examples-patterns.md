---
name: look-design-examples-patterns
description: The Patterns group of the Design examples screen: settings pane, connect row, empty list, starting-point sheet, numbered steps drawer, form drawer, Workspace parts, e-mail parts; their order and frame
module: look_examples
---

## Which patterns are drawn, in which order?
- Patterns (`pg_look_examples_patterns()`, under the parts): the settings pane, the connect row, a list's empty state (DX1 #10859); the starting-point sheet in its three steps and the numbered steps drawer (DX2 #10885), each in the Drawer section's standing frame.
- "Form drawer" (DX3 #11105, `pg_look_examples_form_drawer_pattern()`), after the numbered steps drawer: Application Access' `#api_drawer` at 760 px, head with tile, kind line and state pill, the tabs as `.pg-seg.pg-list-seg`, the Overview tab's groups Details, Summary (Advanced as a closed fold row) and Danger last, the foot with Cancel quiet and Save; under it the danger row in its confirm state (Cancel, Yes, delete).
- After the form drawer: "Screen bar with filters" and "Empty screen" (#11104, `pg_look_examples_ws_screen_patterns()`, `workspace-screen-bar.md`).
- Then, before the e-mail parts: the conversation timeline (#11047, `pg_look_examples_timeline_pattern()`), "Channel bar" (`pg_look_examples_channel_bar_pattern()`, `workspace/workspace-channel-bar.md`), "Workspace list row" (#11079, `pg_look_examples_ws_list_row_pattern()`, live rows in a `.ws-menu-side` box), "Record head" and "Copy button" (#11098, `pg_look_examples_record_patterns()`), "Tools dock" (#11101, `pg_look_examples_tools_dock_pattern()`) and "Flow box" (#11083, `pg_look_examples_flow_box_pattern()`, `workspace/workspace-flows-box-look.md`).
- Between "Copy button" and "Tools dock": "Figure grid" (#11138, `pg_look_examples_figure_grid_pattern()`, `commerce/product-insights-card.md`), "Address block" (#11139, `pg_look_examples_address_pattern()`, `commerce/order-screen-side-panel.md`), "Line row" (`pg_look_examples_line_row_pattern()`, `commerce/order-screen-shipment-card.md`).
- After "Flow box": "Assistant work card" (`pg_look_examples_assist_card_pattern()`, `workspace/workspace-flows-assist-card.md`), "Assistant job record" (`pg_look_examples_assist_record_pattern()`, `workspace/workspace-flows-assist-record.md`), then "Canvas tools", "Add list" and the Flows editor's later parts (`look-design-examples-flows.md`).
- After "Theme picker" (`designer/theme-picker-script.md`) the e-mail drawing's seven parts close the group (DX2b #10930, `pg_look_examples_mail_patterns()`): `look-mail-patterns.md`.

## Which patterns does the phone pane draw?
- Those whose entry has `'phone' => true`, in the group's order: Settings pane, Form drawer, Choice cards, Step line (DX4 #11205). A pattern whose screen changes on a phone sets the flag (`test_look_examples_phone_pane()`).

## What binds a new pattern?
- A pattern copies the markup of the screen that built it and adds no look of its own; a missing rule is asked of the architect. No drawing and no approval round: the patterns are the drawings the owner said yes to (`workflow/decisions-made-panel-12.md`), built.
- It carries the test the parts have (`tests/look_examples_test.php`), and a part it draws leaves the top card's "Not drawn yet" list in the same PR.

## How is a drawer pattern framed?
- The patterns' frame is no `.drawer`, which sets `--bs-drawer-padding-*`: its head and body take `p-5` (16 px, measured on the real `#api_new`; the sheet's head `p-5 pb-1`), as the Drawer section does since DX2. The sheet's cards use the recipe "Look A: starting-point cards" (`.pg-start*`); the steps drawer draws Claude's own guide (`ws_claude_setup_guide()`) with its tile, line and Close, as the real drawer.

## What does the form drawer copy?
- The Overview tab of `#api_drawer` (`api_app_drawer_overview_html()`), shortened: the facts and the key row are left out; the foot has Cancel quiet beside Save, where the real drawer shows Close only for a locked application. Its test: `test_look_examples_form_drawer()`.

Related: docs/memory/ui/look-design-examples.md, docs/memory/ui/look-mail-patterns.md, docs/memory/ui/screen-composition-rules.md
