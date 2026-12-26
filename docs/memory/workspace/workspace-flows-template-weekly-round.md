---
name: workspace-flows-template-weekly-round
description: Flow template "The shop's weekly round" (weekly_round): what it gathers with Find records each Monday, how its report is put together and sent
---

## What does "The shop's weekly round" do?
- `weekly_round` in `ws_flow_templates_ways()` (`includes/workspace/flow_templates_ways.php`): every Monday the overdue sales invoices, the products running low and the form messages older than two days, each found by a Find records box; one report leaves by e-mail.

Related: docs/memory/workspace/workspace-flows-template-two-ways.md, docs/memory/workspace/workspace-flows-records-find-box.md
