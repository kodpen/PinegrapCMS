---
name: channel-screen-redraw-traps
description: Workspace channel screen: which button of the head a refresh replaces, the day label beside the "New" line, a drawer's title with one long word, the create button held while its request runs
---

## Which menu of the head does a refresh replace?
- The head's `.ws-head-actions` can hold two `.pg-menu-wrap`: the Sharing mark (`sharingButton()`) and, after it, the channel's own menu (`channelMenu()`, "More"). The first `.pg-menu-wrap` is not the channel's menu while something is shared.
- `channelMenu()` marks its wrap `.ws-head-more`; `refreshHead()` and the choice of an application's lines find it by that class. A new menu in the head gets a class of its own and is never looked up by `.pg-menu-wrap`.
- Symptom (#20915): after a file was shared by link, the Sharing button became a second "More" until the page was loaded again.

## Who draws the day label and the "New" line?
- `appendMessage(message, previous, pane, line)` alone: the day label when `previous` is null or of another day, then `line`, then the message, which starts a run of its own after a line. `drawMessages()` gives the "New" line as `line` with the real previous message.
- Never pass `previous` as null to make a message start a new run: it also asks for a day label.
- Symptom (#20923): the day stood a second time above "New · 1 message", between two messages of the same day.

## What does a long one-word channel name do in a drawer's title?
- `offcanvas()` gives its title `text-break`, so the title of every drawer made by it breaks inside a word.
- Symptom (#20921): at 390 px the Export drawer was wider than the screen and stood scrolled; the drawer that shares a channel with a guest writes the same title.

## What happens when "Create the channel" is pressed twice?
- `channelForm()` disables its save button while the request runs and gives it back when the server refuses; the same button saves Edit channel and makes a channel from a note.
- Symptom (#20917): the second press answered "There is already a channel with this name." over the channel just made.

Related: docs/memory/workspace/workspace-channel-head.md, docs/memory/workspace/share-links-channel-sharing.md
