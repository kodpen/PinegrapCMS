---
name: site-problem-report-send
description: The site's side of the problem report's send (steps SR3a, SR3b): the call, the headers by identity, the 256 KB cap, what each answer does, the installation id, what the consent text says
---

## What does the site call?
- `POST` to `pg_vendor_api_url('/reports')` (`https://api.kodpen.com/v1/reports`), with no key. The body is the report of `pg_problem_report_build()` as one JSON: `format` 1, the sections as `pg_problem_report_sources()` names them (`js_errors` among them).
- At most 256 KB. A larger report drops signatures from its longest list, the least seen first, raising that list's `more`, until it fits; a report is never cut in the middle.
- Only what the site sends and how it reads the answers is written in this repository (`workflow/decisions-made-product-220.md`).

## Which headers go with it?
- Always `X-Pinegrap-Install`: the installation id, 32 hex. `User-Agent` is `Pinegrap/<version>` and nothing more.
- With the Hostname (choice 2): `X-Pinegrap-Site`, as every call to the vendor carries it.
- Anonymous (1): no `X-Pinegrap-Site`, no `X-Pinegrap-Env`, no `Authorization`, no cookie. `pg_vendor_api_options()` adds the site and the environment to every call today, so the send passes neither; the environment is in the report's own section.

## What is the installation id?
- 32 hex from `random_bytes(16)`, made when the report is first switched on. It is kept with the last send's state in a file under `data/`; the choice itself is the `config_text` row `problem_report`. No column and no table.
- A new one is made whenever the identity choice changes, either way, so an anonymous id is never tied to a Hostname.

## What does each answer do?
- 202: sent. "Last sent" is written.
- 400, 413, 422: refused. This report is not tried again; the card says it was refused.
- 429: the wait of `Retry-After` is kept (a day where it is absent); nothing is sent before it, "Send now" included.
- 403, 500, 503, any other status, no answer: tried on the next day's pass.
- Never in a visitor's request, never an error on a page.

## What does the consent text say?
- Owner (2026-12-13, `workflow/decisions-made-product-221.md`): a report is kept 90 days; the sender's IP address is not stored; switching the report off erases nothing sent earlier, it goes when its 90 days are up.
- The Privacy centre's transfer row says the same (`core/privacy-inventory.md`).

## What is not verified until the intake is open?
- The owner tells the agent channel when the intake answers. Until then the send is tested against a stand-in answer only and the PR says so; one report end to end is checked after that word.

Related: docs/memory/plans/site-problem-report-steps.md, docs/memory/platform/vendor-api-client.md, docs/memory/platform/problem-report-summary.md, docs/memory/workflow/decisions-made-product-221.md
