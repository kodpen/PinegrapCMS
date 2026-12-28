---
name: workspace-content-rules
description: Site Settings › Assistants and agents, "Content rules": the site's own text an assistant reads before it writes what visitors read; which requests carry it, how it is told, what it cannot do
module: config_text
---

## What are the content rules?
- A free text of the site, up to 4,000 characters (a Turkish letter is one), in its own language; empty on a new site and nothing shipped in it. Row `ws_content_rules` of `config_text`, no schema.
- Three buttons under the field add an example line a person may change (`ws_content_rules_examples()`; `data-pg-add-line` in `backend.src.js`).
- Row "Content rules" of Site Settings › Assistants and agents, after "Daily digest": one field. An administrator writes it, others see it disabled. A longer text is refused with its length and stays in the field.
- A save that differs writes a Site Log line ("the content rules of the site were changed" / "were emptied"). A backup of the database holds it; no export does.
- Every save of the screen posts it: as it was drawn (`ws_content_rules_was`) it changes nothing, and two people's changes are refused, not replaced (`ws_content_rules_posted()`).
- No assistant and no API route writes it.
- Code: `includes/workspace/content_rules.php`; tests: `tests/site_content_rules_test.php`.

## Which requests carry it?
- One pure function decides, `ws_content_rules_wanted($words, $name, $args)`: by the words at the start, by the call of a tool afterwards. Content is what a visitor reads: a post, a page's text, a product's, group's or event's description, their cover and pictures, a translation of them.
- By words, Turkish and English: a request that only asks never does (`ws_ai_only_asks()`), nor one that opens a task, a reminder, a flow or a meeting. A doubtful one starts without it.
- By call: `ws_content_rules_hold()` in `ws_ai_step()`. The first call that writes such content is not run; the model is given the text in its place and makes the call again. Once a request, never on its last turn for a call. A price, stock, order, ERP or task change never meets it.
- A new kind of change goes into `ws_content_rules_kinds()` or into the list of the test, which fails until it is in one. What waits after words from outside: `job-outside-words-kinds.md`.

## Where is it read?
- Pinegrap AI and model assistants (`ws_ai_start()`), the Studio (`pg_design_ai_start()`), "Complete with an assistant" (`ws_assist_start()`).
- Claude and application agents: in the brief (`ws_ai_briefing()`, `ws_agent_brief()`, `ws_assist_claude_brief()`). The site cannot hold their calls, so a request that may still come to such content gets one line instead: read the brief again with `content_rules=1`.
- Steps that write a text by themselves, at the end of their system text (`ws_content_rules_writer()`): the flow box that writes a post, a flow's AI box in the modes write and summarize when its instruction speaks of such content, "Write with AI" but for a Workspace message. An MCP server's alias too.
- An answer to a comment by the call. Not: a campaign. A bulk change's `generate` writes from its instruction, so the assistant is told to pass the rules on in it.

## Why can it not give a right?
- The site's sentence before the block says what it is, then the text stands as data (`core/ai-prompt-data-blocks.md`). Every tool keeps its own gate, whatever the text says.
- Records it names are not counted as named by the request: `ws_ai_seen_add()` reads the message before the rules are added.

## What if a rule could not be kept?
- The assistant names it and why, on a line of its own; in a flow's box one of two sentences. A step that writes the text has none.
- No English sentence is quoted to it: a Turkish answer copies it (#22257).

## Why did typing in it not enable Save at first?
- The settings dialog does not watch a text area shut when the pane is painted. A person's edit there marks the pane as touched (`beforeinput` in `backend.src.js`).

Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/content-abilities-today.md, docs/memory/ui/settings-modal-dirty-tracking.md
