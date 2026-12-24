---
name: agent-question-stack-top-panel
description: Plan agent-question-stack, the channel bar's one panel behind every chip (CT1) and the news pill over the conversation (CT2); which memory files the bar makes stale
---

## What opens on a chip? (CT1)
- Every chip opens the same panel; the pressed chip's part comes first, the others follow in the order catch-up, "Waiting for you", pin, "Shared outside". A part is drawn only while its chip's state holds (the pin's too on a phone, where its chip may be missing).
- From 768 px a popover under the chips, right edge on the row's, 380 px wide, never higher than the pane less the head and the row (it scrolls). Under 768 px a sheet from the bottom over a dimmed page, as the writing box's tools sheet (`workspace/workspace-channel-composer.md`).
- It closes on a press outside, Escape, Back on a phone, or a second press on the chip; the focus goes back to the chip. It lies over the conversation and never moves it.
- Each part: a round icon tile (amber where the chip is), a title, one quiet line, then the actions the old row had and no new one:
  - "While you were away": the counts as words; "Sum up what I missed" (the one filled button; the summary opens under the part and scrolls, 40vh), "Go to where you were mentioned" or "Go to new messages", "Overdue tasks", and "Done" (what Close did: the chip goes until a newer message).
  - "Waiting for you": the open items as rows, the reader's own first with the amber pill, each with Go.
  - "Pinned message": who wrote it and its text; "Go to the message".
  - "Shared outside": the share row's sentence and Manage.

## What is the news pill? (CT2)
- When the channel opens with a catch-up, a pill floats at the top centre of the conversation (`--pg-surface-1`, `--pg-shadow-float`, round): an accent up arrow, "N new messages", "· <name> mentioned you" from 576 px, the filled "Sum up what I missed" (opens the panel at its part), and Close.
- A press on its words goes where Go goes: the first unread mention, else the "New" line (`workspace/workspace-channel-new-line.md`).
- It goes on Go, on Close, and once the "New" line was read in the visit (`newLineRead()`). Close takes only the pill away; the chip keeps the count until Go or "Done", so the news stays reachable.
- It never changes the conversation's height, is not drawn with the keyboard up, and is announced once (`aria-live="polite"`). Late tasks alone draw no pill, only the chip.

## Which tests change? (CT2, red first)
- `test_workspace_channel_catchup_is_a_quiet_pill_that_never_scrolls`: now the pill floats and only the summary in the panel scrolls.
- `test_workspace_channel_catchup_goes_away_once_used_and_comes_back_with_news`: the same rules, read by the chip and the pill; added: Close leaves the chip.

## What does the stack change in the bar? (AQS2, AQS3)
- Where the stack is drawn the "Waiting for you" chip and its part leave the kind `question` out: the people they listed it for are the people who get the stack. `ws_channel_open_items()` and the API's `open_items` are not changed. Before AQS2 lands the chip counts agent questions as the old line did.

## Which memory does AQS4 correct?
- `workspace/workspace-channel-catchup.md`, `workspace-channel-catchup-dismiss.md`, `channel-open-items-line.md`, `workspace-channel-overview.md` and the share bar's line in `workspace-channel-identity-motion.md` describe the four rows; each is rewritten to the bar, none kept beside it.
- The owner's earlier looks at those rows (`workflow/decisions-made-workspace-24.md`, `-34.md`, `-57.md`) are replaced by his word of 2026-12-24 (`workflow/decisions-made-workspace-94.md`); what they settled about behaviour (the line goes once used, the reader's own first, no closed share row) holds.

Related: docs/memory/plans/agent-question-stack.md, docs/memory/plans/agent-question-stack-top-bar.md, docs/memory/workspace/workspace-channel-catchup-dismiss.md
