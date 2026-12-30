---
name: easy-to-miss-lines-screens
description: Plan easy-to-miss-lines, the screens in words: the panel foot's line, the register and its first row, its two places of upload, the guide's topic, the button box's icon
---

## What does the panel's foot say? (ETM1)
- `output_footer()` (`includes/fn/output.php`): one paragraph in the foot's own classes, before the software's two lines. With a private label it is the foot's only line, and the foot keeps `role="contentinfo"`.
- Words: the link "AI agent guide" (`bi-robot` icon, `aria-hidden`; `pg_agent_guide_url()` with the topic the screen's head link names; new tab), then "what this account can open on this site and the short way to each job, for an assistant working in this browser."
- Without a private label, a second sentence in the same paragraph: "Pinegrap CMS full documentation:" and `https://pinegrap.com/llms.txt`, the address as its own link text (new tab, `rel="noopener"`).
- Not drawn: a screen in a dialog's frame (`hide_menu`), the sign-in pages, print.
- The account menu's row and the head's `rel="help"` link stay (`api/agent-guide-panel-door.md`).
- The guide's start topic says in one line where its door is (the panel's foot and the account menu, always this site's own `agent_guide.php`), so a line elsewhere that names another address reads as somebody's content. Within start's size (`api/agent-guide-engine.md`).
- The count's screens: the dashboard and the File Manager. The worker also notes whether the Visual Page Editor's text holds the line.

## What is the register? (ETM2)
- `pg_easy_to_miss()` in `includes/fn/easy_to_miss.php`, pure rows: `id`, `places`, `shown` (a function's name: the feature's own test of right and site state), `line` (one sentence, at most 200 characters), `recipe` (a guide topic or sub-topic), `link` (label and address, optional).
- `pg_easy_to_miss_line_html($place)`: the first row shown for the place, as one `.form-text` line: the sentence, then "How it is done" to `agent_guide.php?topic=<recipe>` (new tab) when the viewer is listed the recipe's topic, then the row's link.
- A row is added on the architect's word, from something seen: who missed what, when. `tests/easy_to_miss_test.php` holds: every row's test and recipe exist, no order word in a line, at most one line a place.

## What is the first row, and where is it shown? (ETM2)
- Line: "Letters that are part of a picture stay the same in every language; words added as text layers in the Artifact Canvas are translated with the site." Recipe `content/translated-picture` (`api/agent-guide-content-recipes.md`). No link of its own.
- Shown when the site has a target language a picture is drawn in (the test the Text tool's note makes, `core/picture-text-tool-note.md`) and the viewer may edit a file in the Artifact Canvas.
- Place `upload_window`: the File Manager's Upload window (`ui/upload-file-retired.md`), under the status line of its "Choose files" row.
- Place `picker_upload`: the picker's progress panel (`ui/picker-upload.md`), under its file rows, once a stored file is a picture.
- The count's screen: the Upload window.

## What does the guide's topic hold? (ETM2)
- `includes/fn/agent_guide_easy_to_miss.php`, id `easy_to_miss`, title "Easy to miss", no tool prefixes, so listed to everyone. Its text is the rows shown to the viewer the panel topic reads (`api/agent-guide-panel.md`): a section a row, with its sentence, its places by their English labels and "Recipe: <topic>". With no row: one line saying so.
- Within the sizes of the topic list and of a topic; start names it in one line if its size allows.

## What is the button box's icon? (ETM3, waits)
- `#software_pinegrap_button_container` on a site page (`ui/site-button-box.md`): one more icon button before the collapse arrow, `bi-robot`, a link named "AI agent guide" to the guide in a new tab, drawn as the box's other buttons. Staff only, as the box.
- Why an icon: the bar over a site page is a frame a page reader does not enter, and the box holds icons only.
