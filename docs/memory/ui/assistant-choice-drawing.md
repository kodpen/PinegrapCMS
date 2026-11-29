---
name: assistant-choice-drawing
description: The drawing of the row "AI features" of Site Settings › Assistants and agents (2026-11-29): boards A1 to A3, the row opened, its states, the Premium question; its Turkish labels in English
---

## Where is it?
- `docs/memory/ui/assistant-choice-drawing/choice.html` with `choice-dark.jpg` and `choice-light.jpg`. Its labels are Turkish as the owner reads them; this file names them in English as the code does. The assistants' names on it are made up.
- It is the composition of plan `assistant-choice`; every part on it is one the panel has: a folded row of the pane (`ui/settings-fold-rows.md`), a plain select, one line of help, the look's invalid state. A step builds it from the panel's classes, not from the sheet's.
- Posted in the agent channel as the picture of poll 275 (message 16042): board A3 is the question asked of the owner. The posted picture shows a face before each assistant's name in a select; the sheet here shows the plain select the step builds.

## Board A1: the row opened
- The pane with its rows in order: Claude, Pinegrap AI, Workspace agents, then the new row "AI features" (icon `bi-magic`), MCP servers, Voice.
- Opened: a help line "Choose which assistant runs the features that answer inside a click. Work in a channel, a note or a task picks its assistant where it is asked."
- The field "Every feature" (a select, here Pinegrap AI) with the help "A group not chosen below follows this."
- The kicker "Groups" and six lines, each a name with what it covers under it and a select at its right.
- The six: "Sites and pages from a description" (the "Describe it" start, the Sketch tool, "Sort it for me"), "Write with AI" (product, page and form fields, the rewrite of a message), "Translation" (the AI translation engine), "Incoming e-mail" (the suggestion and the reply draft on a new conversation), "Workspace drafts and summaries" (status, scheduled message, recap, bulk change), "Flows" (a flow from a description, the AI box of a flow).
- A select reads "Same as every feature" or an assistant as "name · provider". Under a group given to another service: that provider's terms in one small line with an info icon.
- Last, the link "Add a model assistant".
- Beside it the same at 390 px: a group's select under its text.

## Board A2: the row's states, and a feature when its assistant cannot answer
- Left, the folded row four times: "All by Pinegrap AI"; "All by Atlas"; "2 groups by another assistant · the rest by Pinegrap AI"; and "Atlas cannot answer" with the pill "Not ready", opened by itself.
- In the last one, two groups in the invalid state: one whose assistant lacks its key ("Atlas cannot answer: its key is missing or cannot be read on this server. The features of this group do not run until it is put right."), one whose assistant was removed (the select reads "Removed assistant"; "The assistant chosen no longer exists. Choose another.").
- Upper right, the "Describe it" start with the failure where it draws an error today: "Atlas cannot answer." and under it "The assistant that runs this feature is chosen in Site Settings › Assistants and agents." with the link "Open the setting".
- Lower right, a cut answer: "The answer was cut short: the plan came out too long for this many pages." and "Try again with fewer pages."

## Board A3: the question of poll 275
- The same site without Premium under the two answers. Left "Yes, on every site": Pinegrap AI's row reads "Runs with a Premium licence", pill "Off"; the row "AI features" reads "All by Atlas"; the "Describe it" start works.
- Right "Premium only": the row "AI features" reads "Premium licence needed", pill "Off", its select disabled; the start shows "Pinegrap AI is off." and "This feature opens with a Premium licence."
- Only the answered side is built; the other is deleted from the sheet when the owner's answer is recorded.

Related: docs/memory/plans/assistant-choice.md, docs/memory/plans/assistant-choice-steps-2.md, docs/memory/ui/settings-fold-rows.md
