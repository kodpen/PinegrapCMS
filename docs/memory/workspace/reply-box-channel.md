---
name: reply-box-channel
description: A channel reply's answered message drawn as a small box hooked to the reply (quoteBox() in workspace.js, .ws-msg-replyto), on the Decisions tab, the discussion panel and the guest page too
---

## How is a reply drawn in a channel?
- `messageNode()` gathers the answered messages (`parent_id` first, then `message.quotes` in their order) and puts a `.ws-msg-replyto` column over the body with one `quoteBox()` button each.
- The box (`.ws-msg-quote`): 1 px border colour frame, `--pg-radius-sm`, small text in `--pg-fg-2`; the sender's name in bold (`.ws-msg-quote-name`), then the words, cut after two lines (`.ws-msg-quote-text`, line clamp). `width: fit-content`, `max-width: 100%`: as wide as its words, never wider than the column.
- The hook: `.ws-msg-replyto::after`, a 1 px vertical line in the border colour from the last box's lower edge, `.75rem` in from its left end, down into the reply. Several answered messages stack, one hook under the stack.
- Room: `margin-block: .3rem` on `.ws-msg-replyto`, what the parts of a message keep between them. At 0 the box touched the name row's badge and the text stood against it (#23454). An answer never joins the group above it (`messageNode()`, `!message.parent_id`), so the box always has a name row over it.
- No reply icon: the box and the hook say it is a reply.

## What does a click or a tooltip do?
- A click brings the answered message into view and lights it up (`jumpTo(id, true)`); a deleted one goes nowhere. A reply of another channel (a decision the Decisions tab gathered from every agent channel) opens that channel at the answered message (`item.channel`). One not loaded yet reads "An earlier message" and still jumps (the jump loads it).
- The tooltip is `quoteTitle()`: "Name: excerpt", then "Show the message this answers". A deleted one reads "An earlier message".

## Where else is the same box drawn?
- Decisions tab: the same node with the same room; the tab has no rule of its own for it.
- Discussion panel (320 px, `message-parts-narrow-column.md`): the same node; the box follows the column by `max-width: 100%` and `overflow-wrap: anywhere`.
- Guest page (`workspace_guest.js` `drawMessage()`, `workspace_guest.css`): `.pg-guest-quote-wrap` with its own `::after` hook holds `.pg-guest-quote` inside the bubble, the box on the page's surface colour, the same `.3rem` over and under it.
- The server sends no box for a deleted or hidden answered message (`ws_guest_quote_reached()`), so the guest sees none. The guest's message carries only `parent` (at most 120 characters, a longer text cut with "…" by `ws_guest_quote_excerpt()`), not the further `quotes`, so an answer to several shows one box there.

## Why?
- Owner (2026-12-16, agent channel message 2799, with a picture): a reply shows the message it answers as a small bordered box above it, hooked to the reply; it replaced the 2 px quotation line. "bizde sohbet sağlı sollu değil tek yönlü (asistan sohbetleri böyle ama orada benzer olabilir)". Built by #15808; no table, column or setting.
- The talk with an assistant draws the same box over the person's bubble: `assistant-talk-line-bar.md`.
