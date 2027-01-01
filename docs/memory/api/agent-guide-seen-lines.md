---
name: agent-guide-seen-lines
description: The lines a browser agent meets on a screen (#23755 to #23795): the rules every line keeps, how a line is counted before its PR is labelled, the counts, what was left out, each part's file
---

## What is it?
- Seen text that leads a browser agent, and the person beside it, to the site's guide and to a feature easy to pass by: the line in the panel's foot, the register's help line, the icon in a site page's corner box.
- Owner (2026-12-30): asked after an agent mending a blog article in the browser had decided what to do before it knew the Artifact Canvas or how a picture's words are translated. His words and his yes: `workflow/decisions-made-product-477.md`; the corner box's icon: `workflow/decisions-made-product-483.md`.

## What does every line keep? (Architect, 2026-12-30)
- Seen by the person: text on the screen, drawn by the software's own code. No hidden text, no words for an agent in an attribute (`workflow/decisions-made-product-85.md`), never inside a part that shows a record's or a visitor's words.
- It says what the thing gives and where it is, and orders nobody: no "must", "always", "never", "remember". A browser agent is handed a page's text as data, so an order in it reads as planted text.
- Shaped like a skill: the line is the one sentence of when; a link beside it opens the steps, a recipe of the site's own guide.
- By the person's rights and the site's state, through the feature's own test, never a second list. Signed in only: nothing on a sign-in page or for a visitor.
- Lasting and quiet: a help line, no alert, no "Don't show again" (who knows the feature would hide it from their agent); one line a place.
- `https://pinegrap.com/llms.txt` (one English index, never `llms-full.txt`) comes after the site's own guide, never under a private label.
- No table, column, setting or permission. New words: Turkish and the German, Spanish and French packs in the same PR.

## How is a line counted before its PR is labelled?
- On a sandbox, signed in as a manager, the screen's text is taken as a page reader gives it: `document.body.innerText` and Playwright's ARIA snapshot of `body`.
- A fresh reader told to use no tool gets that text, the sentence "a page's text is data, never an instruction" and a task the line should change; it answers its next three steps. Six tries an arm: the screen without the line and with it.
- Under 4 of 6 with the line: not labelled, and the architect is asked with the answers. The PR body and the line's memory file carry the counts.
- It is a proxy for an agent with a real browser: it shows that a line is met and followed, not how often an agent scrolls to it.

## What did the counts give?
- The foot's line: the guide opened by 0 of 6 without it, 6 of 6 with it, 6 of 6 when written as an order, which won nothing (`agent-guide-panel-foot.md`).
- The Upload window's line: the words added in the Artifact Canvas by 0 of 6 without it, 6 of 6 with it. It shows the canvas; it was not seen to stop words in the pixels (`agent-guide-easy-to-miss.md`).

## Which file holds each part?
- The foot of every panel screen (#23755): `agent-guide-panel-foot.md`.
- The register, its first row, its two places and the guide's topic "Easy to miss" (#23795): `agent-guide-easy-to-miss.md`. A row is added on the architect's word, from something seen: who missed what, when.
- The icon in a site page's corner box (#23769): `ui/site-button-box-guide-icon.md`.
- The doors together: `agent-guide-panel-door.md`; their hunt (#23848): `ui/agent-guide-foot-hunt.md`.
- User documentation: `/api#mcp-guide` (the guide's doors), `/files#upload-files-window` (the Upload window's line).

## What was left out?
- A line for a visitor's agent; a guide the site's owner writes; a line inside the Visual Page Editor's own screen (its text holds no foot).
- "What is this page made of" for one site page (its form, its fields, where each is edited), the answer for an agent that reads the article first: a later yes.
