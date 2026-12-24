---
name: api-money-sentence
description: The one sentence that says how money is counted (hundredths in every currency, yen too) in the MCP skills, tools and guide, the API document and GET /meta, and what minor_units means
---

## How is money said to an application?
- "Money is in minor units: hundredths, also in yen.", word for word, in the orders and products skills, the MCP instructions, the guide's start, the OpenAPI document, the API console and `currency.money_format` of `GET /meta`: minor units are hundredths in every currency, 500000 is 5000 yen (#20020). An example follows where there is room; the compact MCP instructions have none left. A money field says "Hundredths in every currency: 1999 is 19.99."
- `currency.minor_units` of `GET /meta` is the number of decimals shown (0 for JPY) and scales nothing. The skills called amounts the currency's smallest unit before, so a yen order read 100 times too high.

Tests: `tests/mcp_skills_test.php`. Related: docs/memory/api/mcp-skills.md, docs/memory/commerce/market-currency-whole-units.md
