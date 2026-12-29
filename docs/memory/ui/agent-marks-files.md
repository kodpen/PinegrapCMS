---
name: agent-marks-files
description: The marks of assistants and agents: a hexagon for someone else's model or an agent, the function pg_agent_mark_file() that answers the file, the SVG files in two cuts, how a mark is added
module: agent_marks
---

## What does the frame say?
- Round, with initials or a picture: a person. A hexagon: someone else's model, or an agent. A character: ours, Pinegrap AI and the Site keeper (`plans/pinegrap-ai-icon.md`).
- The shape in a hexagon comes from the name, never from the provider's logo, in a colour of our own; no letters. The decision and its reason: `workflow/decisions-made-product-462.md`.

## Which function answers a mark?
- `pg_agent_mark_file($kind, $name, $size)` in `includes/fn/agent_marks.php`, pure; it answers a path under the software directory (`assets/images/agent-marks/…svg`) or ''. No screen picks a file by itself.
- `'assistant'`: `$name` is the provider's id in `ws_model_providers()`, or `claude` for the site's own Claude assistant. A provider with no shape of its own, or not in the list, gets the dashed hexagon.
- `'agent'`: an agent without a picture, the chip, whatever its name.
- `'model'`: `$name` is the model's name as the agent reported it. A name nobody knows gives '' and the text stands alone. The mark is no check of what the agent said.
- `$size` is the size drawn, in CSS px: above 34 the cut with the light facet, else the plain cut.
- The file is not in `functions.php`: whoever draws a mark requires it (`platform/request-memory-ceilings.md`).

## Where does a provider name its mark?
- In its row of `ws_model_providers()` (`includes/workspace/model_agents.php`): `mark`, and `models`, the beginnings of its models' names in small letters. Llama and Command are models of no row; `pg_agent_marks_models()` holds theirs beside the rows'.
- Alibaba Cloud, Azure OpenAI, OpenRouter and Perplexity have `mark` `other`, the dashed hexagon, and no beginnings: no shape is drawn for them yet. Only these share a mark; every drawn one has a colour no other has.
- A name is compared in small letters, spaces, colons and underscores read as a hyphen, and without the maker before the last slash (`openai/gpt-5.4` is ChatGPT's) or before Amazon's dots (`us.anthropic.claude-…`). A beginning counts at a word's end only: `gpt-`, not `gpt`.

## What are the files?
- `assets/images/agent-marks/<mark>.svg` with the facet and `<mark>-plain.svg` without, on a 64 box: `claude`, `chatgpt`, `gemini`, `mistral`, `llama`, `grok`, `deepseek`, `command`, `local` (a custom address), `agent`, `other`.
- Sizes: 56 px on a card, 34 at a line's head, 26 in a list, 18 before a model's text.
- The smallest part goes by itself: the plain files of `claude` and `chatgpt` hold an `@media (max-width: …)` rule, which an `<img>` reads against its own drawn width. The pen nib's slit goes at 26 px, the bubble's dots at 18. So the marks are drawn as `<img>` with `width` and `height`, never pasted inline.
- `alt=""` where the name stands beside the mark. The colours are the same in the light and the dark theme.

## How is a mark added?
- Drawn from the name's meaning, looked at beside the provider's logo and changed if the two could be taken for each other; a colour no mark has. Two files, the row's `mark` and `models`; the Design examples pattern "Agent marks" draws it by itself.
- No integrity list is edited: the reference is the release's own tree, and an update brings every file under `assets/` (`core/file-integrity-check.md`).

## What holds it?
- `tests/agent_marks_test.php`: every row, unknown, empty and capital names, each file there in both cuts, no letters or pictures in a file, no colour twice.

Related: docs/memory/workspace/model-provider-marks.md, docs/memory/ui/look-design-examples-patterns.md
