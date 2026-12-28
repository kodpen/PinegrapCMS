---
name: customer-guest-project-hunt
description: Bug hunt of a project whose customer is a guest of one Workspace channel, walked from both sides: a lost first request, videos on an iPhone, rows in use, words kept while sending, a line far back, files, the link line
module: workspace/guests
---

## What was the area?
- A customer who never used the Workspace is let into one channel of a project by a link: the first look, writing, a drawing, a poll, a task, three weeks away; the team answers, gives a new link (the hand-over to a colleague), archives and ends. Walked at 390 and 1440 px.

## What does the guest page do now?
- The first request (`enter()` in `workspace_guest.js`) that gets no answer, or is refused for the moment ("Too many attempts"), shows the reason with "Try again"; the page keeps the link and asks with it again. Before, the page was dead and a reload said to open the link again, because the address no longer held it.
- A row the guest is in the middle of is left standing by a redraw (`rowInUse()`): words for a poll's "Other" row, the open emoji, a film or a sound that plays. What it missed is drawn when it is let go (`drawLeft()`). A deleted message, a closed or withdrawn poll and a guest who only reads are drawn at once.
- Words written while a message is on its way stay in the box (`wordsLeft()`); an answer to another line begun meanwhile stays too.
- Pressing an answered line that is not on the page brings the earlier pages until it is, ten at most (`goToLine()`); from there "Earlier messages" goes on.
- A dropped or pasted file is answered with a line; the browser no longer opens it in place of the conversation. A paste that carries words too stays a paste of words.
- An empty channel says "No messages yet." to a guest who only reads, and asks only one who may write to write the first message.
- Files are sent in parts to a player that asks (`platform/get-file-byte-ranges.md`); an iPhone plays no video without it.

## Which line does the channel get for a link?
- "… shared this channel with …" once, and again only after "Stop sharing"; another link for the same guest is "… gave … a new one-time link" or "… a new link, valid until …" (`ws_guest_link_line()`).

## What has no door for a guest, by design?
- Adding a file, a tag, a poll or a task, closing a task, muting, an e-mail or push message: a guest has no account and no address (`workspace-guests-hunt.md`). The task card and its state are read only.

## What read clean?
- Opening the link on a phone, writing, the team's answer, a poll and a task card arriving by themselves, a finished task shown as done, the team's bell for a guest's message, the page of an archived channel, a used link, an ended link, and the old browser after a new link.

## What was left?
- No "new since your last visit" mark and no sound or title while the page is in the background: a feature. The channel's topic is only a tooltip. `@name` of a guest calls nobody, as a guest has no notices.
- Not walked: a note read by the guest, and the project moved to another channel.

Related: docs/memory/workspace/workspace-guests-hunt.md, docs/memory/workspace/workspace-guests-shared-hunt.md, docs/memory/workspace/guest-page-content.md
