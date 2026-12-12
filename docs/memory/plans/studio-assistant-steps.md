---
name: studio-assistant-steps
description: Steps SA1-SA14 of the plan studio-assistant (claim as [plan:studio-assistant] <step>) and what SA1 to SA7 change
---

## Which steps?
Each waits for the one before it: they share `assets/js/designer_ai.js` and `includes/designer_ai.php`. SA7b: `studio-assistant-steps-3.md`; SA8 to SA13: `studio-assistant-steps-2.md`; SA9b, SA9c: `studio-assistant-steps-4.md`. A screen step is built from its board of `designer/studio-assistant-drawing.md`.

- SA1 (M) The tab: the Assistant in the right column, the scope, the start. Screen step, boards A, D3, D4.

- SA2 (M) The work's list, Stop, "Go on" and "Start again". Screen step, boards B2, D1.

- SA3 (M) The Context row and the ring. Screen step, boards D1, D2.

- SA4 (M) Attachments: the "+" menu. Screen step, board B1.

- SA5 (M) Page details and design details as proposals. Board B3.

- SA6 (M) Find and replace and "Place a component" as tools. Boards B3, B4.

- SA7 (M) The server's check after every proposal. Boards B3, C1.

- SA7b (M) A missing permission, said and given where the assistant is chosen. Screen step.

- SA8 (L) The browser check: ready test steps in the Preview frame. Screen step, boards C1, C4.

- SA9 (M) The Console: read without asking, a line by permission. Screen step, boards C2, C3.

- SA9b (M) The conversation remembered, "New conversation". Screen step.

- SA9c (S) "Show earlier" in the tab's list. Screen step.

- SA10 (M) A picture drawn in the Artifact Canvas and placed. Screen step, board B4.

- SA11 (S) "Build the site from a description" from the tab.

- SA12 (M) Recipes: the guide's sub-topics and the tool that reads one.

- SA13 (M) "Fix what is found": the Studio's own findings as a request.

- SA14 (S) Close-out (`studio-assistant.md`).

## What does SA1 change?
- `#sd-ai-panel` is built inside the right column as its third tab (`initRightPanel()`, `_sdRcolShow('assistant')`); the bar's Assistant button and its shortcut open it; nothing is appended to the body. The part `ai` is still loaded on demand.
- Scope "Selection", "Page", "Whole design" sent as the request's scope; Selection passes the selected node's id. With nothing selected it starts on Page.
- The start's rows write a sentence into the box; a row whose step has not landed is not drawn. The refusals of D3; the narrow form of D4.

## What do SA2 and SA3 change?
- SA2: every tool call of a request adds a line (what, where, the result) to its list, shown as it happens and kept after it. A stopped or refused request keeps its list and transcript; "Go on" reads the page again and gives both back. A new request gets the page's last lists.
- SA3: Context is the request's tokens over the model's window, by the four kinds of board D1; amber from 80 %; at 90 %, or on "Compress", older rounds become list lines and "Older steps were summarised" is shown.
- SA3, the ring: "Today" from `pg_ai_quota()`; "This month" is the daily allowance times the month's days, used counted from this site's own tokens; with no daily limit figures without a percentage; with Claude the Context row alone.

## What do SA4 to SA7 change?
- SA4: "Upload a file" stores the file in the design's folder (made at the first upload, named after the design); "Choose a file" and "Choose a folder" open the file manager's picker (`ui/picker-site-lists.md`). Chips in the box; a picture goes as a picture, a folder as its files' names, kinds and sizes. `get_file.php` decides what a person may attach.
- SA5: operations `page_details` (title, description, address, search and share fields) and `design_details`, in a proposal's set; applied by the screens' own save functions, whose checks stay.
- SA6: tool `replace_text_many` over the matcher of `PGFindReplace`, its hits shown before Apply; operation `place_component` with a palette block, a shared component (variant, open fields) or a My library entry, by id.
- SA7: `pg_design_ai_check()` after a proposal is made: links, files, bound data, components left unfinished; the assistant may answer its result once, then it is the proposal's line.
