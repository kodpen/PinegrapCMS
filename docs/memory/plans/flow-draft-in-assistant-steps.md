---
name: flow-draft-in-assistant-steps
description: Steps FA1-FA5 of plans/flow-draft-in-assistant.md: the permission card, the tools that raise it, the Flows gallery card, the windows' list of abilities
---

## FA1: what is the card?
- Tests first. A tool that stops because the application lacks a permission keeps it in the request's work file, and the answer gets the card "Permission needed" under it: the application's name, the permission by its Application Access label, one sentence on what the request wanted.
- "Give the permission" shows to a person who may open Application Access. Its confirm names the application and the permission. On yes one giver writes it, with a Site Log line, and the request is asked again once by itself. The giver is the Page design one made general (`designer/studio-assistant-permission.md`) and gives only what Application Access offers.
- Anybody else reads who can give it. A stop for the person's own right is a sentence, never this card.
- One builder and one card for every window: the panel's Assistant column, a talk in the Workspace, an answer in a channel, the Studio's Assistant. Claude's talk draws it from its route's refusal.

## FA2: which tools raise it?
- A test walks the tool register (`ws_ai_parity()`): a tool that needs a permission raises the card; none answers with a sentence alone.
- `propose_flow`: one function names what each box kind needs of the application ("Write a post": form records or pages). The card comes before the flow, and the flow is drawn after the yes. A box the person may not use is left out by name.
- What the assistant cannot know (which place for posts, which channel) it asks, one question at a time (`workspace/assistant-talk-ask.md`). The answer carries the flow draft card with "Open the flow".

## FA3: how is the gallery's card put together?
- Beside "Empty canvas", the same card shape: the AI mark, the title, one sentence, and one button "Describe it to the assistant". No field.
- The button opens the panel's Assistant column by the column's own width rule (`ui/assistant-panel.md`): docked beside the screen where it fits, over it below that. The talk gets the guide "Describe your flow: what starts it, what should happen and who should hear of it" and three examples that fill the box and send nothing.
- A flow drafted while the person is on the Flows screen opens on the canvas with the strip "check every box before you publish"; elsewhere the card's "Open the flow" opens it.
- Where the person may not use assistants (`core/assistant-right.md`) or none is set up, the card is dimmed with one sentence.
- The one-sentence action leaves the gallery; `ws_flow_ai_sketch()` stays only if another caller needs it.

## FA4: what is common to the windows?
- One list of the windows a person asks an assistant in and the tool groups each offers, held by a test.
- A group a window lacks is a row with its reason: a channel's direct message has no look at the screen and no form fill, as there is no screen behind it.
- Every other gap is closed in the step, or named to the architect when it is a step of its own.

## FA5: what does the close-out write?
- `workspace/workspace-flow-ai-start.md` rewritten, a file for the permission card, the line "Asking for a permission" of `plans/pinegrap-ai-claude-parity.md` corrected, a product part with the owner's two sentences, both plan files deleted.
