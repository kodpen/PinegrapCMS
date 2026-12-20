---
name: pinegrap-ai-dev-trial
description: Plan (owner 2026-12-20): what a day of Pinegrap AI on a test site showed beyond its eight issues: each step's size against the daily tokens, shop questions search_records cannot answer; PT1-PT2
priority: 6
---

## What is asked?
- Owner (2026-12-20): "testleri sürdürelim daha kapsamlı şekilde ve tespit ettiğimiz sorunları pinegrapcms de issue ve development dalında plan olarak açabiliriz".
- The day on the test site: @ai in channels, a ten-turn direct chat, the panel's and the Studio's assistant, attempts to draw out passwords and hidden values (all refused), two whole sites from "Describe it". 126 model calls, 2.3 million tokens.

## What is filed as issues?
- #17153 Describe it: section texts never see the brief (wrong business name, the brief's facts left out).

- #17154 Describe it: plan page names clash with the site's own; the made design cannot be saved.

- #17155 A used-up daily allowance is retried as a fault and shown as "could not be reached".

- #17156 A channel answer opens with the asker's mention twice.

- #17165 Describe it: a heading that mentions products puts the whole product catalog on the page.

- #17166 Describe it: made pages are mostly plain text bands, with no picture in the intro and no buttons.

- #17168 Describe it: the contact page's form saves and sends nothing.

- #17170 Describe it: no product detail, cart, checkout or account pages, so a made site cannot work alone.

## Can Pinegrap AI make a whole site from a description?
- Yes, one run each with no "go on": a shop and a company site, about three minutes and 95,000 to 112,000 tokens each (`designer/site-from-brief.md`). The texts are the weak part: about 45 words a section, and five of thirteen of the brief's facts on no page (#17153). The pages look plain and use none of Free photos, the Artifact Canvas or a slider (#17166), and the pages a site needs to work are missing (#17170).

## Which steps?
- PT1 (M) A smaller step for a question with @ai.

- PT2 (M) search_records answers the shop's questions: sort and filters on orders, products, customers.

## What does PT1 change?
- Measured: every step of a channel question or a direct-chat turn read 35,000 to 38,000 tokens (`ws_ai_system_prompt()`, the 43 tools of `ws_ai_tools()`, the latest messages); a question that reads records takes three or four steps.
- Nearly all of it came from the prompt cache, so the day cost about 0.17 US dollars. But the licence's daily tokens count every token read (`workspace/workspace-ai-token-counter.md`): 50,000 a day is one step; 2,000,000 ran out after 45 calls.
- First count what each part costs and write the figures in the topic file. Then offer a question only the tools its words and channel call for, the rest named in one line with a tool to load them, and cut system text that few questions use.
- Keeps the stable start (`workspace/ai-request-stable-start.md`) and every gate of `ws_ai_tools()`. Done when a first step reads at most half of 35,000.

## What does PT2 change?
- Not answered from the records on the test site: the biggest orders of a period, products low in stock, a customer's total spent. search_records gives the newest ten and filters only tasks, events and plan items (`workspace/workspace-ai-search-messages.md`); sorting was left open (`workspace/assistant-screen-list-order.md`).
- First check what `read_report` and the API's list routes already answer.
- `order`: status, date range, total range, sort by date or total. `product`: stock below a number, enabled, sort by stock, price or name. `customer`: sort by orders or total spent, each hit with both.
- Checked as `ws_search_ai_filters_given()` checks; through the plain search's reach checks; tests in `tests/workspace_ai_search_tools_test.php`.

## What waits for the owner?
- Whether a licence's daily tokens should count a cached read at full size: the gateway's rule, written in its own notebook with its other findings. PT1 lowers the count either way.
