---
name: firewall-december-hunt
description: Bug hunt of the firewall after December 2026's changes - honest requests, new doors, the log and its switches: fixed (row cap, reference, masked links, JSON refusal), read clean, left as issues
---

## What did it fix (#22627)?
- The log's size limit removed older rows of a log far below it, because it read the newest id as a row count (`waf-log-aggregation-and-cap.md`).
- A reader refused twice quoted a code the log did not hold (`waf-false-positives-and-reference.md`).
- The log masks the secret of every link that opens by itself, the waiting room's screens, the data download, a product feed and the reorder mail included (`waf-log-request-url-masking.md`).
- An API client, the MCP server's client and the panel's own calls got the block page as HTML; they get JSON (`waf-block-page-wording.md`).

## What did it try on a sandbox and find right?
- Monitor mode refuses nothing: content, the sensitive limit and an automatic ban are only recorded.
- An automatic ban, the ban shield with its end and `Retry-After`, and `waf_unban.php` for one address and for `--all`.
- The All Requests limit: 300 calls pass, the 301st gets 429; one log row with the count.

## What did it only read?
- Web Bot Auth: host, time, key and size checks, no relief from the country rule.
- The order of `waf_run()`, the script lists for service callbacks against today's endpoints, and the sensitive list (`withdraw.php` is on it).
- The own limits of the storefront customer token, online withdrawal, booking, tickets and the waiting room; the door check-in, whose users are staff.
- The ban notice e-mail: its plan, its samples and their masking; the Site keeper's set-up, for administrators alone; the canvas file routes, which count on the application's limit as any API call.
- The lines of the firewall settings against the code; the keep periods of the log and the text log.

## What was left for a decision?
- An application's own requests per minute above the All Requests limit is never reached (#22632).
- An HTML entity before a short word in rich text is refused (#22633).
- A form sent to a flow's web address is judged before its key (#22634).

## What was not tried?
- The country rule over HTTP (no location database on the sandbox), a real signed agent, a real provider's callback, a sent notice e-mail, a payment return after the phone changed its network.

Related: docs/memory/waf/rate-limits-ip-lists-hunt.md, docs/memory/waf/request-inspection-hunt.md, docs/memory/waf/waf-log-screen-hunt.md
