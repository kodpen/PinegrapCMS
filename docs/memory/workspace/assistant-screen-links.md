---
name: assistant-screen-links
description: The assistant names a screen as a link (Notes, Tasks, Planning Board, a panel screen): the brief's screens block, find_screen, the link check of an answer, the screen link buttons (#17183)
---

## What was wrong? (#17183)
- Asked where to take notes, the assistant wrote Notes in bold, not as a link, and said it did not know the site's address: the brief never named which screens exist or where.

## What is the assistant told now?
- `includes/workspace/assistant_talk_screens.php`. In a channel, a discussion, a talk and the panel's Assistant column (one brief, `ws_ai_briefing()`), `ws_talk_screens_parts()` adds to the standing part: the rule, the `screens` data block (the Workspace's sections the asker may open, one "label: full address" a line) and where the panel screens are found.
- The sections come from `ws_nav_groups()` (the main menu's Workspace list, under its gates); the panel screens from the Ctrl+K list `pg_panel_search_screens()` under `pg_panel_search_viewer_gates()` (`api/agent-guide-panel.md`). One list each, no second one.
- Whose rights: the asker's own (`assistant-screen-rights.md`).
- Pinegrap AI finds a panel screen with `find_screen` (words; at most `WS_TALK_FIND_SCREENS` screens of the asker's, label and full address), in tool group `screen` so it is sent only when the words call for it or `load_tools` loads it; a task's and a note's answer has it too, the Studio's does not (`assistant-windows-list.md`). Claude is pointed to the guide's panel topic, which lists the same screens.
- The rule, in the brief and in `ws_ai_system_prompt()`: a screen named is a Markdown link to an address given; never a made-up one; never "I do not know the site's address". The link offers the screen; nothing moves the person (`workflow/decisions-made-product-234.md`).
- Addresses are full (`URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY`).

## Which Markdown links does the message renderer draw? (#17209)
- `ws_format_text()` (`includes/workspace/render.php`) links `[label](https://…)`, `mailto:` and a site-relative `[label](/path)` (a page of the site, as an answer writes it; one slash only and no backslash, so never another host). Any other `[label](address)` draws its label alone, never the raw marks; the plain text reads the label too.

## Which links in an answer stay links?
- `ws_talk_screen_links_keep()` runs on both answer roads: `ws_ai_deliver()` (Pinegrap AI) and `ws_api_claude_answer()` (Claude). Words with no address under the software folder are untouched, nothing read.
- `ws_talk_screen_links_check()`: a link (Markdown or bare) under this site's software folder stays when its address is one of the asker's screens; a screen address they may not open, or a file that is not in the folder (made up), becomes text (the label; a bare one the screen's name or its plain path). A relative screen link gets the full address. A record's, a file's or another site's address is left as written.
- `ws_talk_screen_links_check()` is a courtesy, not an access gate: it keeps an answer from offering a screen that would refuse the reader. Each screen checks its own rights, and a tag is resolved with the reader's rights. A record's address passes the check as written, so never rely on it to hide a record.

## What stands under the answer?
- In the panel's Assistant column `ws_talk_extras()` passes `ws_talk_screen_link_buttons()` to `ws_talk_link_buttons()`: after the reports' buttons, each screen the answer links that the reader may open, once, same tab, then the tagged records; at most the same limit (`ui/assistant-panel-cards.md`). In a channel the link in the words is the way.
- The Studio's tab draws no link buttons and is left so.

## Tests?
- `tests/assistant_screen_links_test.php`: the block, the panel gates, find_screen, the link check, the buttons, the wiring.

Related: assistant-screen-named.md, assistant-screen-rights.md, assistant-screen-block.md, assistant-talk-rules.md, ui/assistant-panel-cards.md, api/agent-guide-panel.md
