---
name: workspace-daily-digest-setting
description: The daily digest's setting (DD1): its row in Site Settings › Assistants and agents, its config_text JSON row, the copy of Claude's summary, topics, Save refusals
---

## Where is it set?
- Site Settings › Assistants and agents, the folded row "Daily digest", after Pinegrap AI (`ws_assistants_fold_order()`). Opened, one column: the switch "Write a daily digest", "Written by", "Hour", "Channel" (help "Everybody who reads the channel sees the digest."), "What it covers". Card `#pgset-ws-digest`, drawn by `ws_digest_settings_card_html()` in `includes/workspace/digest.php`; an administrator's, disabled for others.
- Why: owner (2026-12-10) wants the digest switched on in the settings (`workflow/decisions-made-product-201.md`), plan `assistant-daily-digest`, step DD1.
- Claude's row keeps, in place of its hour and channel, the digest's line and "Set in Daily digest" (`ui/settings-claude-row.md`).

## Where is it stored?
- One JSON row of `config_text`, name `ws_daily_digest` (`WS_DIGEST_SETTING`): on, writer (`claude`, `ai`, or empty while nobody chose), hour 0-23, channel_id, topics, known, quiet, by (who switched it on, `ws_digest_by()`, kept till switched off and on; 0 before DD2). Read with `ws_digest_config()` (writer: `workspace-daily-digest-writer.md`), written with `ws_digest_save()`; no schema (`data/config-table-no-varchar.md`).
- The first read on a site, with no row, copies Claude's daily summary from `config.ws_claude_summary_hour` / `_channel_id` (`ws_digest_seed()`: on when both were set, then writer Claude; off, writer empty; every topic) and writes it with `pg_config_text_claim()`, so two first reads write once. Those columns are not read after that.
- `ws_digest_config()` reads past `pg_config_text()`'s cache: a save in the request changes it.

## Who may write it, where, on what?
- "Written by" lists the writers that are ready (`ws_digest_writers()`: `ws_claude_ready()`, `ws_ai_ready()`); a stored writer that is not ready stays listed as "(not ready)", and so does a stored channel, so a Save does not change them.
- Channel: open, not archived, and a ready writer may be asked there (`ws_digest_channels()`, `ws_claude_channel_allowed()` / `ws_ai_channel_allowed()`).
- Topics (`ws_digest_topics()`, key: label): mail E-mail, orders, approvals Waiting for approval, flows Flows that failed, tasks Tasks and deadlines, stock Stock and campaigns, figures What changed (help "Only what differs from a usual day."). Keys never renamed.
- Offered only when its tool is in `ws_ai_tool_names()` (`ws_digest_topics_offered()`); one not offered keeps its value. `known`, the DG2 topics ticked on an older row: `workspace-daily-digest-sheet-wider.md`.

## What does a Save refuse?
- Only when on: no ready writer, a channel the writer may not be asked in, no hour, no topic offered ticked (`ws_digest_check()`, marked on `ws_digest_writer`, `_channel`, `_hour`, `_topic`). Off is never refused and keeps what is valid.
- A writer and channel posted as stored while on are not checked: the pane has one Save, so refusing a writer no longer ready refused every card, Pinegrap AI's own switch among them. The row's line says what is missing (`ws_digest_fold()`, `ws_digest_problem()`).
- A channel since archived or deleted is not listed, so its select posts 0: while on, that keeps the stored channel too (`workspace-daily-digest-hunt.md`).
- Written only when it differs (`ws_digest_changed()`), with the Site Log line "the daily digest of the workspace was changed".
- The topics' boxes post as a list: `ws_digest_topic` is in the category's `lists` (`includes/settings/registry.php`), or the pane's save is refused.

## Who reads it?
- Claude's summary (`workspace-claude-daily-summary.md`) through `ws_claude_summary_config()`: written only when on and the writer is Claude. Its instruction does not read the topics yet.
- Pinegrap AI's digest (`workspace-daily-digest-ai.md`), when the writer is Pinegrap AI, in the name of `by`.
- Tests: `tests/workspace_digest_test.php`.
