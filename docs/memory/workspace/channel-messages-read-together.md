---
name: channel-messages-read-together
description: Files, e-mails, polls, approvals, read receipts and agent requests of a channel's messages are read by list: the functions, what must stay, the figures, what is left
---

## Which reads of a channel's messages go by list?
- Files: `ws_message_files_read()` (`messages.php`) gives `ws_message_payload()` the names, `ws_canvas_card_states()`, `ws_canvas_part_rows_map()` and `ws_voice_panels_present()` of the page. Without them the payload reads for its one message. Each one-row function is the list function with one id.
- E-mails shown: `ws_mail_read_rows()` reads the marks once and writes the ones that move in one INSERT (`ws_mail_read_marks_write()`); `ws_mail_reminds_read()` and `ws_mail_notice_read()` take a list.
- Polls: the applications behind them with `ws_message_app_ids()`. Questions: the rights of the people they mention with `ws_rights_for_ids()`, held in `$held['rights']` by `ws_question_departments_hold()`.
- Questions put to people: `ws_agent_question_away_for()` keeps each asked person's quiet hours, the reader's time zone and one moment in `$held` for the page (45 questions 378 → 277, with quiet hours set for everybody 522 → 371).
- Approvals and read receipts: the channel through `ws_channels_by_ids()`. The change of a flow is asked only for an approval a flow's box waits on (`$waited` of `ws_approval_answers_asked()`).
- Agent requests: `ws_agent_requests_with_agents()` hands the agents on with the rows, in the panel's page and in `GET /workspace/assistant-requests`.

## Why, and what did it cost before?
- A screen's queries are its time on a slow database server (#21053). `ws_channel_open` with 45 messages, before → after: files 262 → 162, e-mails 261 → 131, questions 653 → 375, polls 175 → 131, approvals 180 → 125, read receipts 167 → 123, agent requests 170 → 131. CPU and memory stay as they were.
- In the search of a channel's files 190 → 90, on the Files tab 188 → 88.

## What must a change here keep?
- `ws_rights_for_ids()` decides nothing: it hands `ws_rights()` what that would read (`workspace_excluded` of the profile). An account that is not there gets the rights of nobody. A new column `ws_rights()` reads belongs in its SELECT too.
- An empty list of conversations marks nothing; `0` still means all (`ws_mail_notice_read()`).
- The marks are written in the order of their key and never go back (`GREATEST`): two people who open a channel at once do not deadlock (6 processes, 300 rounds, 45 conversations: no error, the same rows). Opened again, nothing is written.
- `tests/workspace_messages_read_together_test.php` runs the payloads over SQLite and counts: 40 messages cost as many queries as 4, and each is drawn as it is alone, for every kind of reader. A new table or column on that way must be added to its world.

- Cards of live pages and joined canvases: `ws_canvas_cards_read()` (`canvas-cards-read-together.md`).

## What still costs a query a row?
- A joined canvas whose own file is its drawing: the document of the drawing, one a card.

The API's lists of requests: `api-agent-requests-read-together.md`.
