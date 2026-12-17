---
name: dashboard-v2-ai-card-ask
description: The dashboard Assistant card's field "Ask the assistant": which assistant it asks, the column it opens, the talk's newest line under it, when it is drawn
---

## What is "Ask the assistant"?
- Owner (2026-12-14, `workflow/decisions-made-product-234.md`): the card keeps its digest; its field opens the docked panel with the person's one talk. Plan `assistant-talk` AT12 replaced the box "Chat with an assistant" (a talk in a channel others read, its picker, its channel note, the browser's kept ids).
- Under the job box (while Claude is off: under the proposals), a ruled section: the field "Ask the assistant" and a round Send. Send posts api.php `assistant_talk_send` with `place: "dashboard"` (`pg_assistant_panel_place()`), so the line's place line reads "Dashboard", then opens the column on that assistant's talk (`window.pgAssistantPanel.open(from, true, key)`, `ui/assistant-panel.md`), as does "Open the talk". The answer is read there, never in the card.
- Before #15901 the field always asked Pinegrap AI while the column opened on the picker's choice: after choosing Claude the sent line was not in the talk shown.
- Under the field: the talk's newest line, "Pinegrap AI · 15:24 · This week has…" ("You" for the person's own), its words cut to 80 characters (`PG_DASHBOARD_V2_AI_TALK_LINE`); a file sent alone shows its name, and "Open the talk", which opens the column. No talk yet: neither.
- `pg_dashboard_v2_ai_talk()` gathers (`ws_talk_find()`, `ws_talk_last_line()`), `pg_dashboard_v2_ai_talk_data()` builds (pure), with the card's own load; the card polls nothing.
- Drawn only where the talk opens: after the talk's schema step, the assistant the column opens on (`pg_assistant_panel_pick()` with `pg_assistant_panel_chosen()`: the picker's choice this session, else Pinegrap AI, else Claude) switched on, and `ws_talk_open_refusal()` empty, so not for a person whose "May use assistants" is off. Registry agents and MCP aliases are not asked from it.
- The digest's "Ask about it" puts "About today's digest:" (or yesterday's) in the field and focuses it: `dashboard-v2-ai-card-digest.md`.

Tests: `tests/dashboard_v2_ai_test.php`. Related: dashboard-v2-ai-card.md, assistant-panel.md, assistant-writing-box.md
