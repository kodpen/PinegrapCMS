---
name: bug-hunt-areas-api-refusals
description: The bug hunt in the refused calls report (2026-12-10): api_refusals.php, the Refused calls card and GET /reports/api-refusals; the faults fixed, what was read clean
module: api_refusals
---

## Which area was it?
- `includes/fn/api_refusals.php`, the Refused calls card of Application Access (`api_settings.php`) and `GET /reports/api-refusals` (`includes/api/resources/system.php`), with `tests/api_refusals_test.php`. The second hunt here after `bug-hunt-areas-agent-guide.md`. PR title "[iş] Bug hunt — API refused calls".

## What was fixed?
- Refusals logged with no error code (the MCP endpoint's own 400, 401, 405 ...) were one row per path with the highest status; they are now a row per status (`api/api-refusals-report.md`).
- The API's `total` was the sum of the capped read (2,000 raw groups), so an id walk made it fall short; it is counted on its own now.
- The card named the documentation screen's trial credential `__test__<user id>`; it reads "Calls tried on the documentation screen".

## What was read and found clean?
- Folding matches the router: the same placeholder narrowing (int to digits, enum and string to one segment), the same route order per method, `also_accepts` counted, HEAD logged as GET, the path normalised before it is logged and stored without the query string.
- The MCP prefix: only `/mcp/` is stripped, no REST route starts with it; a tool's path values are rawurlencoded, so a value never adds a segment.
- Who sees it: the card is on a manager screen that already lists every application; codes, paths and names are escaped; a guide section links only a topic the viewer reads.
- The API's `days` and `limit` are bounded by the route's params; `from` uses the same window as the read.

## What was seen and left?
- An id walk past the read cap still shows its route's count short in the rows (only `total` is exact): folding ids in SQL needs `REGEXP_REPLACE`, which MySQL 5.7 lacks.
- A refusal of a trial credential already replaced reads "A removed application": its name is gone with the row.

Related: docs/memory/api/api-refusals-report.md, docs/memory/workflow/bug-hunt.md
