---
name: assistant-daily-digest
description: Plan (owner 2026-12-10): a daily digest Pinegrap AI or Claude writes, switched on in Site Settings and shown on the dashboard's Assistant card, which is improved with it; steps DD1-DD3
priority: 6
---

## What is asked?
- Owner (2026-12-10, said to the architect directly, `workflow/decisions-made-product-201.md`): "Günlük özet ayarlardan açılabilir, birde bunun bir widgetı olur veya ajan widgetinda yanıtı görünür ve widget geliştirilir".

## What is there already?
- Claude's daily summary (`workspace/workspace-claude-daily-summary.md`): an hour and a channel on the "Claude in the channels" card, three lines on what is waiting, shown above the proposals of the dashboard's Assistant card (`ui/dashboard-v2-ai-card.md`).
- Missing: a site without Claude has no digest; Pinegrap AI writes none; nobody chooses what it covers.
- What Pinegrap AI reads for it grows with the plan `agent-reach` (AR1, AR2, AR6).

## Which steps?
Each waits for the one before it.

- DD1 (M) The digest's own setting: Site Settings › Assistants and agents, row "Daily digest".

- DD2 (M) Pinegrap AI writes the digest.

- DD3 (M) The Assistant card shows the digest; what the card gains with it.

## What does DD1 change? (screen)
- A folded row "Daily digest" (`ui/settings-fold-rows.md`), state line "Off" or "Every day at 08:00 · Pinegrap AI · #channel".
- Opened, one column: the switch "Write a daily digest"; "Written by" (Claude or Pinegrap AI, only one that is ready); "Hour"; "Channel" (where the writer may be asked), help line "Everybody who reads the channel sees the digest."; "What it covers": E-mail, Orders, Waiting for approval, Flows that failed, Figures. A topic whose tool has not landed is not offered.
- The hour and channel of the "Claude in the channels" card move here with their values; that card keeps a line with a link to the row.

## What does DD2 change?
- `ws_ai_tick()` queues the digest as `ws_claude_summary_queue()` does: once a day after the hour, a `ws_ai_requests` row with the mark, asked in the name of the administrator who switched it on, so every tool answers what that person may read.
- The instruction is built from the chosen topics: at most eight lines, each one fact with its record's tag, the day's e-mail by box and count, never a customer's address or a mail's text. Text only: it mentions nobody and proposes nothing. It counts in the daily token counter (`workspace/workspace-ai-token-counter.md`).

## What does DD3 change? (screen)
- The digest is the card's first part: head line "Today's digest · 08:00 · Pinegrap AI", then its lines as rows; a line opens its record, else the message. Under them two quiet buttons: "Ask about it" (the chat box answers in the digest's thread) and "Open it".
- States in words: before the hour "Today's digest comes at 08:00." with yesterday's lines under "Yesterday"; failed "Today's digest could not be written." and the reason; off: an administrator sees "Daily digest is off." with the link "Turn it on" to the settings row, others see nothing.
- What the step fixes on the card as it meets it: a waiting agent question shows two lines of its words before it is cut; the heading and the sentence of an empty "Proposals waiting for your approval" become one line.
- The step opens the dashboard on a sandbox, light and dark, and fills "Screen check".

## What waits for the owner?
- Nothing. No schema: the setting is one JSON row of `config_text` (`data/config-table-no-varchar.md`), read and written with `pg_config_text()` / `pg_config_text_save()`; DD1 copies Claude's hour and channel from `config` into it and reads the row from then on (`workflow/decisions-made-product-201.md`).

## What is not built?
- A dashboard card of its own for the digest: it lives on the Assistant card. A digest per person; a digest by e-mail.

## Close-out
- The architect deletes this file once the steps have landed and checks `workspace/workspace-claude-daily-summary.md` and `ui/dashboard-v2-ai-card.md` against them.
