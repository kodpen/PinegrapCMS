---
name: pinegrap-ai-overview
description: Start file of Pinegrap AI's writes: what a change kind is, the rules that bind every one, which file holds which kinds, how a new kind is added, the register beside Claude
---

## What is it?
- Pinegrap AI, the software's own assistant, writes nothing itself: `propose_change` puts a change under its answer as a card, and the person who asked applies it with their own rights. Claude and an application propose the same kinds through `workspace.changes.propose`.
- Plan: `docs/memory/plans/pinegrap-ai-claude-parity.md`.

## Which rules bind every kind?
- Pinegrap AI proposes a kind only while its application holds the kind's read and write scope; the refusal names the permission and where it is granted (`ws_ai_store_scope_refusal()`).
- A write goes through the function the Site API's route calls, checked when proposed and again before it writes.
- "For this job" applies at once only what goes back: a delete, a send, a payment, a refund, an amount and what starts a flow or a paid engine are asked every time (`ws_talk_leave_kinds()`, `ws_change_tier()`).
- An id must have been marked read by a reading tool (`ws_ai_seen_record()`).

## Which file holds which kinds?
- Store: `pinegrap-ai-store-writes.md` (return, gift card), `pinegrap-ai-store-writes-more.md` (commission, cart quote).
- Content: `pinegrap-ai-content-writes.md` (menu item, short link, folder), `pinegrap-ai-agenda-writes.md` (comment, form, calendar, booking), `pinegrap-ai-campaign-writes.md` (campaign, contact group, event location), `pinegrap-ai-translation-writes.md` (glossary term, translation update, a group's members).
- Design: `pinegrap-ai-design-writes.md` (an earlier version of a page, a release bundle, a page's times: a person presses every time; ads, auto dialogs, regions).
- The rest of a task: `assistant-task-rest-writes.md` (notes, restore, copy, checklist item, repeat, hand-over, time, timer).
- Workspace: `pinegrap-ai-workspace-writes.md` (tasks, notes), `pinegrap-ai-workspace-writes-more.md` (table row, flow, plan item, memory entry, e-mail answer).
- The register of what Claude reaches and Pinegrap AI has: `pinegrap-ai-parity-register.md`, its write routes `pinegrap-ai-parity-writes.md`.

## How is a new kind added?
- In a file of its own beside these, named in `ai_kind_files.php` (`workspace-assistant-load.md`): scopes, the kind for `ws_change_types()`, who may (`ws_change_allowed()`), its check, `ws_change_write_<kind>()`, its rows for `search_records`.
- Then: its case in `ws_change_check()`, its class in `ws_talk_leave_kinds()`, its name in `ws_change_reader_name()`, a field without a column in `ws_change_moves()` (`workspace-change-moves.md`), the page cache test's list, its routes in `ws_ai_parity()`.
- Its name has at most 20 characters (`pinegrap-ai-translation-writes.md`).

Related: workspace-record-changes.md, assistant-job-leave.md, workspace-change-names.md
