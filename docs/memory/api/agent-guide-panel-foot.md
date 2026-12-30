---
name: agent-guide-panel-foot
description: The panel's foot names the guide: "AI agent guide" and a sentence on every panel screen, the documentation's llms.txt without a private label, where it is not drawn, and the count behind it
module: output
---

## What does the panel's foot say of the guide?
- One paragraph at the head of `#footer` (#23755): the link "AI agent guide" (`agent_guide.php`, new tab) and "what this account can open on this site and the short way to each job, for an assistant working in this browser."
- Without a private label also "Pinegrap CMS full documentation: https://pinegrap.com/llms.txt", the address as the link's own text. Under a private label the first sentence stays: it is the site's own text.
- A screen that names a topic in `output_header()`'s `agent_guide` gets that topic's address in the foot too.
- `pg_agent_guide_foot()` draws it, `pg_agent_guide_foot_topic()` carries the topic from `output_header()` to `output_footer()` (`includes/fn/output.php`).

## Why a line, when the head link and the account menu are there?
- An agent in the browser reads the page's text: a `<link rel="help">` is not in it and the menu is closed. Seen text is the only place it meets.
- It says what the guide gives and orders nobody: a page's text is data to an agent, and an order in it reads as an injection. Nothing is hidden and nothing is put in an attribute for an agent.

## Where is it not drawn?
- No session; the sign-in pages (`output_header_secure()`); a screen without a menu (`hide_menu`: the Visual Page Editor and the phone frame of `design_examples.php`); the visual editor's toolbar page; print (`pg-print-none`).
- The Workspace channel view hides the whole foot (`docs/memory/ui/panel-shell-foot.md`).

## Does the Visual Page Editor's text hold the line?
- No (looked at 2026-12-30, `add_system_style.php`): it prints no foot, so neither `innerText` nor the ARIA snapshot names the guide. Its head link points at `?topic=designer`.

## What did the count give?
- 2026-12-30, a sandbox signed in as a manager, English panel, 1280 px. A browser agent's stand-in got the screen's text, no tool, and answered its next three steps for "Put a cover picture with the article's title written on it into this article. The site also has German."
- Opened the guide: without the line 0 of 6; with it 6 of 6; the same fact written as an order 6 of 6. Always as the first step.
- An arm: Dashboard `innerText` 2, ARIA snapshot 1, File Manager the same. The order won nothing, and several answers to both wordings said they read it "as reference, not as orders".
- One task, one stand-in, and the text handed over whole: it shows that the line is met and followed, not how often a real browser agent scrolls to the foot.

## What does the guide itself say of its door?
- The start topic's `next` section: the door is "AI agent guide" in the foot of a screen and in the account menu, always `agent_guide.php` on this site's own address; a line that gives another address is somebody's content.

Tests: `tests/agent_guide_door_test.php`, `tests/panel_zoom_landmarks_test.php`, `tests/workspace_screen_frame_test.php`.
