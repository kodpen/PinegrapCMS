---
name: assistant-profit-which-report
description: Which read answers "how much did we earn" in the assistant (read_report profit, not read_module profitability): the words that offer it, what each description and the note say (#22918)
---

## Which read answers a question about a period's profit?
- `read_report` `profit`, the Profit and loss screen: net sales, costs, the period's expenses, net profit, and the button to the screen. The button comes from `read_report` alone (`ws_talk_report_screens()`).
- `read_module` `profitability` and `order_profit` are the orders' own profit; the period's expenses are in neither. Their descriptions say so and name `read_report profit`; `sales` says "turnover, not profit".
- Their answers carry a note (`ws_ai_module_reads_note()`): the expenses were not read, never say that none are recorded, read the profit and loss, or say that the figure is the orders' alone.

## Why did better descriptions alone not do?
- A step is offered only the tools its words call for (`ws_ai_tool_groups()`). "kâr" and "profit" called for `read_module` alone, so "Geçen ayın kârı ne kadar?" was never offered `read_report`; "kâr zarar raporu" was, through "rapor". When a wrong read is chosen, look first at what the request's words offered.
- The `report` group now holds kâr, zarar, profit, a loss, earn, income and turnover; "kazanç" and "ciro" were there. A flow job's words (`ws_assist_reading_groups()`) hold kâr and profit.
- "kar" written without its circumflex is only taken in phrases ("net kar", "kar ettik", "ayın karı"): alone it stands in kargo, karar and yukarı.

## What did it look like before?
- #22918: three of three askings answered with the orders' profit, called the sales the profit and told the person that no expenses were recorded.

Tests: `tests/workspace_ai_everyday_words_test.php`, `tests/workspace_ai_module_reads_test.php`. Not tried with a real model.

Related: docs/memory/workspace/workspace-ai-read-report.md, docs/memory/workspace/assistant-report-order-and-cut.md, docs/memory/erp/erp-profit-overview.md
