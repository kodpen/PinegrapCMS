---
name: waf-ban-notice-hunt
description: Bug hunt of the firewall's automatic ban notice: clock-back state, invalid UTF-8 samples, IPv6 range log search fixed; what read clean and what was left
module: waf_notice
---

## Which area did this hunt read?
- All of `includes/fn/waf_notice.php` (plan, state, samples, both mail bodies, send, log search and link) and its writers: `waf_ban_notice_queue()`, `waf_ban_notice_line()`, `waf_ban_notice_parse()` in `waf.php`, the send in `init.php`. Tests: `tests/waf_ban_notice_test.php`, `tests/waf_ban_notice_hunt_test.php`.

## What did it fix?
- Clock going back: a burst time or ban kept in `waf_ban_notice_state.json` from the later clock silenced the rule (a new ban was mailed to nobody) or made the next address a burst until the clock caught up. `pg_waf_ban_notice_plan()` now drops a state time more than 300 seconds ahead of now.
- A sample request whose logged address held a byte that is no UTF-8 character printed as nothing (`h()` returns '' for invalid UTF-8). `pg_waf_ban_notice_sample_text()` turns such a byte into `?` and cuts the address to 300 characters and the method to 16, on a character.
- The log search of an IPv6 range stopped finding its addresses when the prefix held a run of zero groups: `2001:0:0:5::/64` searched `2001:0:0:5:`, but its addresses are written `2001::5:…`. `pg_waf_ban_log_search_ipv6()` keeps the prefix's groups up to a zero group that may be part of `::` (`2001:`); a /128 range no longer gets a trailing colon.

## What read clean?
- One mail per ban vs. one burst: the window edges (a ban exactly an hour old is not recent), a ban queued again while it runs, the same address banned after its ban ran out.
- An empty, corrupt or half-written state file decodes to an empty state: at most one more mail per rule, no lost ban (the bans are already claimed).
- Two senders: the pending file is claimed by `rename()`, so no line is sent twice; the state is read and written under one `flock()`.
- The pending file and state sit in `data/temp/`, under `data/.htaccess` (`deny from all`); the pending file is capped at 64 KB in `waf_ban_notice_queue()`.
- Every printed value goes through `h()`; the subject's values are a validated address and a rule cut to `[A-Za-z0-9._:-]`, and PHPMailer strips line breaks from the subject.
- The request address in the samples is masked (`waf_mask_request_url()`); the samples read only the refused address's rows, newest first, five at most; a failed query gives no sample (`db_items()` returns an empty array).
- The link is built on `URL_SCHEME` and `HOSTNAME_SETTING` from the settings row, not the request's Host; the search is `rawurlencode()`d and `range` is one of the screen's periods (1, 7).
- Notice off, or no valid recipient (`pg_ops_alert_recipients()` validates each address): the claimed lines are dropped. Times print with `date()` in the site's `TIMEZONE`, set by `init.php`, also on the general job.

## What was left?
- A mail the transport refuses is not queued again: the plan has already recorded it. The site mail queue (`queue => true`) makes this rare.
- A ban line written in the instant between the sender's read of the claimed file and its unlink is lost (the writer opened the file before the rename and locked after the read). Closing it needs an inode check in `waf.php`.
- A claimed `.sending` file left by a process that died mid-send is not retried.
- A zone id (`fe80::1%eth0`) never reaches a notice: `waf_is_ip()` refuses it and link-local addresses are not counted.

Related: docs/memory/waf/waf-ban-notice.md, docs/memory/waf/waf-log-request-url-masking.md
