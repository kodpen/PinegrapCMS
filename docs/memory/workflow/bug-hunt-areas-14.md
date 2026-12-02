---
name: bug-hunt-areas-14
description: Bug-hunt areas of 2026-11-29, third part: two jobs walked through the API's tools as a connected assistant would (a product with variants, an order shipped); how a job is hunted
---

## Why jobs?
- Owner (2026-11-29, the architect's window), on the API, webhooks and MCP: "bildiğim kadarıyla ürün vs. birçok alan erişiliyor ancak çok detaylı değil sınırlı. bunları genişletmek işe yarar mı?"
- Architect (2026-11-29): the breadth is there (every route is a tool; the two comparisons with the panel, #5239 and #7967, are closed). What nobody measured is whether a whole job can be finished from the tools alone. Widening by area would add tools nobody misses; a job that stops half way shows what is missing. So two jobs are walked first, and what they find decides what is widened.
- The forms job had its own plan, closed (FP7): what it built is in `api/api-form-submission-writes.md` and its links.

## Which jobs?
- `mcp-job-product`: add a product with three pictures, two attributes that make variants, stock a variant and a price in a second market, then publish it. `includes/api/resources/products.php`, `product_attributes.php`, `product_groups.php`, the files routes, their rows in `includes/api/schema.php`.
- `mcp-job-order-shipped`: find yesterday's paid orders, mark one shipped with its carrier and tracking number, so that the customer's notice goes out as the panel sends it. `includes/api/resources/orders.php`, `shipments.php`.

## How is a job hunted?
- As `bug-hunt.md` says (one worker, one PR, a failing test before each fix, at most eight faults), with the job as the area.
- The worker writes the job down first as the calls a connected assistant would make, read from the tool list and each tool's description alone (`tools/list` as `includes/mcp/tools.php` builds it), before it opens a route's code. Where the descriptions do not say what the next call is, that is a find.
- Then it reads each route of the list: what it takes, what it refuses, what it answers, against what the panel screen of the same job writes.
- A fault (a route that refuses what its schema allows, an answer that lacks what the next call needs, a description that says the wrong thing) is fixed in the PR.
- A gap (the job cannot be finished: no route, a field no route takes) is not fixed by the hunt. The PR's body lists each under "Gaps": the step of the job, what the panel does there, what is missing. The architect turns the gaps into a plan or leaves them; a gap that needs the owner goes to him from the architect.
- No sandbox and no live site: the routes' pure checks are tested, the rest is read. The PR says which calls were only read.

## Where do they stand in the order?
- With the areas of `bug-hunt-areas-12.md` and `-13.md`, taken where a place has no plan step and no `bug` issue; they count in the round of 30 (`bug-hunt-areas-10.md`).
- Each hunt writes its own `bug-hunt-areas-<area>.md`: the calls of the job in order, what was fixed, the gaps.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-13.md
