---
name: connections-drawing-3d-page
description: The page "3D drawings" on Connections: its states, today's use of the licence, the switch that takes 3D drawings off this site, who sees it, which places it links and when the address is asked
module: drawing_3d_page
---

## What does the page "3D drawings" on Connections show?
- `connections.php?service=drawing_3d`, a row of the group AI (`includes/fn/drawing_3d_page.php`, #20506). Four cards: "Status", "Today" (in the place of Connection details, as nothing is typed) "Applications" (their share of the day, `platform/drawing-3d-applications-share.md`) and "Where it is used".
- "Status": pill, one sentence, "Check again" with the time of the last answer; "the last try got no answer" when it was asked since and nobody answered, "the last try was refused: 422 …" when the address refused it.
- "Today": Drafts, Drawings, Turning objects and loops, "12 of 100" with the bar and tones of Pinegrap AI's counter (`pg_ai_quota_view()`), and when they start again, in the reader's own clock. Under a bar "This site's share: 8 of 50" where the address tells one, and whose number ran out (`pg_drawing_3d_used_text()`). A number the address refused reads full until the time it named. Hidden while 3D drawings are off or not in the licence.
- "Where it is used": the switch "Offer 3D drawings on this site", then the Artifact Canvas, and the Workspace assistants and the API once each can draw.

## When do the assistants and the API stand under "Where it is used"?
- `pg_drawing_3d_page_places()`: the assistants while `draw_3d` is among the tools of `ws_assistant_abilities()` and the person may open Site Settings › Assistants and agents (so never with the Workspace off); the API while `api_schema()` has `POST /files/drawings/3d-drafts` and the person may open Application Access.
- Nothing is switched by hand when those are built: a tool or route under another name has to be named there too.
- The Artifact Canvas always stands there, so the card is never empty, on a demonstration site either.

## Which states are there? (`pg_drawing_3d_page_view()`)
- "On"; "No drawing now" (amber: nobody draws or the address is left alone, still offered); "Off" (switched off here, or a demonstration site); "No licence key" with the way to Site Settings › General › Software; "Not in the licence"; "Not known yet" (never answered).
- The list's row has the same pill. On and "No drawing now" count as connected, the others as not connected; none "needs attention", as nobody here can mend it.

## When is the address asked?
- Never while the list or the page is drawn: both read the kept state. The open page's script asks (`drawing_3d_ask`) when the last answer is older than ten minutes, or at once on "Check again", and puts the new pill and cards in place. The request lets the session go first.

## Who sees it, who switches it?
- Whoever may open Connections (a manager or above), whatever the Workspace does: the row, the page, "Check again" and the switch all ask `pg_drawing_3d_page_may_open()`. The row names no Site Settings card (`found_at`), so the searches lead to Connections alone.
- Architect (2026-12-25): the gate is who may open Connections, nothing more; the page's states say the rest. A canvas on a site without the Workspace has 3D too (`plans/canvas-3d-drawings-rules.md`). Under Pinegrap AI's gate, as first built, a site with the Workspace off had neither row nor switch.
- The switch posts at once and is logged.
- It writes `enabled` of the `connect_apps` row `drawing_3d` (`pg_drawing_3d_switch()`); no row means on, so the first "off" makes it. A demonstration site has no switch.

## What does the registry say of it?
- State reader `pg_drawing_3d_offered`, country TR, no personal data: as the Privacy centre's own row (`pg_drawing_3d_transfer()`), which takes its place there while 3D is offered.

Tests: `tests/drawing_3d_page_test.php`.

Related: docs/memory/platform/drawing-3d-client.md, docs/memory/ui/connections-service-page-layout.md, docs/memory/api/connections-registry.md
