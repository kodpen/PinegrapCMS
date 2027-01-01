---
name: dashboard-v2-ai-card-ask
description: The dashboard Assistant card's way "Just ask": which assistants its picker lists, the column it opens, the talk's newest line under it
---

## What does "Just ask" do?
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): the card keeps its digest; its field opens the docked panel with the person's one talk.
- It is the writing box's first way (`dashboard-v2-ai-card-box.md`): the field "Ask the assistant". Send posts api.php `assistant_talk_send` with `place: "dashboard"` (`pg_assistant_panel_place()`), so the line's place line reads "Dashboard", then opens the column on that assistant's talk (`window.pgAssistantPanel.open(from, true, key)`, `ui/assistant-panel.md`), as does "Open the talk". The answer is read there, never in the card.
- The picker lists whom the column lists (`pg_assistant_panel_assistants()`) and the person may talk with (`ws_talk_open_refusal()`); registry agents and MCP aliases are not asked from it. Chosen is the column's choice of this session (`pg_assistant_panel_chosen()`), else the first. Choosing another keeps it for the column (`assistant_panel_state`) and reads the card once more for that talk's newest line.
- A chosen model assistant that can be asked no more falls to the first one: the box names whom it asks. Before #24283, without a picker, the field was left out then.

## What stands under it?
- The talk's newest line, "Pinegrap AI · 15:24 · This week has…" ("You" for the person's own), its words cut to 80 characters (`PG_DASHBOARD_V2_AI_TALK_LINE`); a file sent alone shows its name, and "Open the talk", which opens the column. No talk yet: neither.
- `pg_dashboard_v2_ai_talk()` gathers (`ws_talk_find()`, `ws_talk_last_line()`), `pg_dashboard_v2_ai_talk_data()` builds (pure), with the card's own load; the card polls nothing.
- The digest's "Ask about it" chooses "Just ask" and the digest's writer, puts "About today's digest:" (or yesterday's) in the field and focuses it: `dashboard-v2-ai-card-digest.md`.

Tests: `tests/dashboard_v2_ai_test.php`. Related: dashboard-v2-ai-card.md, assistant-panel.md, assistant-writing-box.md
