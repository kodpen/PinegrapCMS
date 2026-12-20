---
name: sketch-texts-brief
description: The brief a "Describe it" run sends with each section's "Write the texts" request: what it carries, how the server checks it, what the prompt does with it, and why (#17153)
module: sketch_ai
---

## What does a run send with a section's texts?
- `write()` in `assets/js/style_designer_siterun.js` calls `sketchai.write(host, frame, brief)`; `pure.texts()` makes the brief `{name, what, customers, tone}` from `run.plan.brief`, or null when it has neither a name nor a description.
- Each texts request then also posts `brief` and `others`: the headings (`customName`) of the page's other sections, shared header, footer and widgets left out (`_saOthers()` in `style_designer_sketchai.js`).
- "Write the texts" chosen by hand sends neither: its request is as it was.

## How does the server check it?
- `pg_sketch_ai_brief()` (`includes/fn/sketch_ai.php`) cuts each field with `pg_site_brief_limits()` (name 80, what 2,000, customers 300), drops a tone not in `pg_site_brief_tones()`, and gives null for a brief with neither a name nor a description. `pg_sketch_ai_input()` returns it as `brief` and the headings as `others` (each cut at 80, at most 24).

## What does the prompt do with it?
- With a brief, `pg_sketch_ai_messages()` names the business with the brief's name (the registered `ORGANIZATION_NAME` only when the brief has no name), sends "What do you do?" as `business.facts` with customers and tone, and the other headings as `page.other_sections`.
- Its rules: name the business only so; the facts are the only ones it may state, given plainly with their numbers where the section is about them, never only "this section shares it"; invent none; do not repeat what the other sections cover.
- Without a brief the data and rules are as before: the site's registered name, no `business`, no `other_sections`.

## Why?
- #17153: a six-page company site made on dev (2026-12-20) left five of thirteen facts on no page, headed sections after a fact without giving it, named the business with the registered name on three pages and repeated neighbouring headings. The brief had reached only the drawing step (`words()`).

## Tests and what was not checked?
- `tests/sketch_ai_test.php`: the brief's checks, the messages with and without it, the part posting it in a run and not by hand (Node). `tests/site_run_test.php`: the run hands the brief to every page's texts.
- Not run against a live Pinegrap AI: whether the model now uses the facts is the owner's live try.
