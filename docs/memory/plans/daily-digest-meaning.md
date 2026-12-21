---
name: daily-digest-meaning
description: Plan (owner 2026-12-21): the daily digest says what needs somebody and why, never the counts the dashboard shows; the site gathers a sheet, the assistant reads it; steps DG1-DG3
priority: 7
---

## What is asked?
- Owner (2026-12-21, agent channel message 4927, `workflow/decisions-made-product-275.md`): the digest repeats the dashboard's counts and so means nothing; the assistant should say what means more.
- Today (`workspace/workspace-daily-digest-ai.md`): the instruction asks for facts as numbers and forbids advice; the assistant counts with its tools.

## Which steps?
Each waits for the one before it.

- DG1 (M) The digest's sheet, its new instruction, a quiet day.

- DG2 (M) The sheet's wider signs and the topics in the settings.

- DG3 (S) Claude's summary reads the sheet.

## What does DG1 change? (screen)
- New `includes/workspace/digest_sheet.php`: `ws_digest_sheet()` gathers, with no assistant and only what the asker may read, the rows of the chosen topics. A row: its kind (waiting, changed, ahead, broke), its facts, its record's tag.
- E-mail: by mailbox, the conversations open with no answer for over a day, their count and the oldest one's age; never a subject, a name or an address. Orders: paid and not shipped for over two working days, a refund asked and not answered, a payment waiting over a day; the oldest five a kind, then how many more.
- Waiting for approval: the approvals and agent questions with their age. Flows that failed: the flow, the box, how many runs since yesterday.
- Figures: a row only when yesterday or today differs by 30% or more from the same weekday's average of the four weeks before (visits, sales), and the reads the dashboard's brief works out (`pg_dashboard_brief_traffic_order_reads()`, slow pages), called, not written again.
- An empty sheet queues no request and spends no token; the day is marked in the `ws_daily_digest` row so the sheet is gathered once. The Assistant card then reads "Nothing needs you today." where the lines stand (`ui/dashboard-v2-ai-card-digest.md`).
- `ws_digest_ai_instruction()` carries the sheet as a data block and these rules: at most 5 lines (`WS_DIGEST_AI_LINES`), the ones that matter most; rows that are one event become one line; a line tells what waits and how long, what changed and the likely reason, what comes, or what broke and why, and ends with what to do, in words.
- Never a line that only counts, never a zero, never "nothing new"; a number only inside a sentence that says what it means against the usual. It may open a row's record with its tools for the reason.
- Kept: text only, no mention, no proposal card, the mail rule. Tools: answer, fail, search_records, read_record, read_task, read_flow, read_flow_runs; `list_mail` and `read_report` leave the digest's list.
- Tests: the sheet's rows from fixtures, an empty sheet queues nothing, the instruction, five lines. About 800 lines. Opens the dashboard on a sandbox and fills "Screen check".

## What does DG2 change? (screen)
- Rows ahead: tasks of the digest's channel overdue or due today; products sold in the last 30 days whose stock ends within a week at that pace; coupons and campaigns ending within three days; forms unread for over a day.
- Site Settings › Assistants and agents › Daily digest, "What it covers": "Figures" reads "What changed" with the help line "Only what differs from a usual day."; new boxes "Tasks and deadlines" and "Stock and campaigns", ticked on a stored row. Keys unchanged, no schema.

## What does DG3 change?
- Claude's daily summary (`workspace/workspace-claude-daily-summary-brief.md`) gets the same sheet and rules in its brief; an empty sheet asks nothing of Claude.

## What is not built?
- Reading a mail's words for the digest; a proposal card from the digest; a digest per person.

## Close-out
- The architect deletes this file and `plans/assistant-daily-digest.md`, whose steps have landed, and checks the `workspace/workspace-daily-digest-*.md` files against the steps.
