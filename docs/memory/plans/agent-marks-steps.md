---
name: agent-marks-steps
description: Steps AG1-AG4 of the plan agent-marks: the marks and their one function, the Workspace's lists and faces, the small mark on a channel line, the settings rows; each screen in words
---

## Which steps?
- AG1 (S) (`includes/fn/agent_marks.php`, `assets/images/agent-marks/`, `includes/workspace/model_agents.php`): the mark files, the provider rows that name them, the one function with its tests, the family on the Design examples screen. Screen check.
- AG2 (M) after AG1 (`assets/js/workspace_side.js`, `assets/js/workspace.js`): the Workspace's lists and faces. Screen check.
- AG3 (S) after AG2 (`assets/js/workspace.js`): the small mark on a channel line. Screen check.
- AG4 (S) after AG1: Site Settings' rows, the dashboard card when it speaks as Claude, and the close-out. Screen check.

## AG1: what does it do?
- The shapes of `agent-marks-shapes.md` become SVG files, one a mark, each in two cuts: with the facet, and plain for 34 px and below.
- A row of `ws_model_providers()` (`workspace/model-provider-marks.md`) names its mark and the beginnings of its models' names, as `claude-`, `gpt-`, `gemini-`.
- One pure function answers the file for an assistant, an agent or a model's name, and nothing for a name it does not know. Tests: every row, an unknown name, an empty one, a name in capitals.
- Design examples: every mark at the four sizes, beside a person's round picture.

## AG2: what does the Workspace show?
- The list's "Chats": people first, round; after the hairline Pinegrap AI with its own picture, then each assistant with its hexagon at 26 px, name and time as today (`workspace/workspace-menu-chats.md`).
- The writing box's picker and the Assistant column's head: the same mark at 26 px.
- A message's face, the members row, the agent card, mentions, "Who has seen it", proposals and run records: an agent's uploaded picture clipped to the hexagon; else, for a model assistant, its provider's mark; else the chip. `agentFace()` and `ws_assistant_avatar()` ask AG1's function.
- `ws-ai.svg` and `ws-assistant.svg` go once nothing reads them.
- The sandbox: a channel with a person, a model assistant and an application agent, light and dark, 1,440 and 390 px.

## AG3: what does a channel line show?
- Under an agent's name, before the model's text (`ws-msg-model`): the mark of that model at 18 px, plain cut, 5 px before the text. No model reported, or a name nobody knows: no mark, the text as today.
- The line's height does not change. The mark has no title of its own.
- The sandbox: three agents of three providers and one unknown name in one channel.

## AG4: what else?
- Site Settings, Assistants and agents: each row's picture by the same function (`workspace/workspace-agent-settings.md`). Where `assistants-pane.md` has rebuilt the pane, its one list is the place.
- The dashboard's Assistant card when it speaks as Claude: Claude's mark at 2rem in place of the gradient circle (`pinegrap-ai-icon.md`, PA2).
- Close-out by the architect: this plan's three files go; `ui/agent-marks.md` keeps the rule, the function and where a mark is drawn; `pinegrap-ai-icon.md` loses what this plan replaced.

## What does a test count?
- Every provider row has a mark file that exists; no two rows share a colour; no mark file holds a `<text>` or an `<image>`.
- A person's picture is never drawn in a hexagon and an agent's never in a circle: one test reads the two face builders.

## What does every step keep?
- The screen follows `agent-marks.md` and `ui/screen-composition-rules.md`.
- Texts through `lang()` and `php tools/tr_add.php`; `check_look.php`, `check_bs6.php --strict`.
- AG2 and AG3 touch one file one after another, never two workers at once.
