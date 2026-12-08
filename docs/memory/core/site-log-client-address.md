---
name: site-log-client-address
description: Which address a site log row, an order, a form submission, a payment call and the ERP audit log record: pg_auth_request_address(), the visitor behind a trusted proxy (#2044, PR #14549)
---

## Which address does the site log record?
- `log_activity()` (`includes/fn/forms.php`) and its copy in `get_file.php` write `pg_auth_request_address()` (`includes/authentication.php`) into `log.log_ip`: the address the session rows carry, which is the visitor the firewall resolves behind a trusted proxy (`waf_client_ip()`, Cloudflare and the operator's Trusted Proxies list) and the socket peer otherwise. Outside a request (the scheduled jobs on the command line) it is empty.
- Before (#2044) both copies wrote `REMOTE_ADDR`: behind cloudflared or Cloudflare every panel action was logged as the proxy (`IP ::1` on dev.pinegrap.com) while the sessions screen and the firewall log showed the real address, so the log could not say who acted from where.

## Why does e-mail-a-friend read the same helper?
- `email_a_friend.php` counts the rows of the last day by `log_ip` to apply its daily limit for visitors without edit rights: it compares against the same address the rows now carry, or the limit would never match behind a proxy.

## Which other records read the same helper?
- `orders.ip_address` (checkout, Retrieve Order, reorder, counter sale), `forms.ip_address` of a submission, the buyer address handed to a payment provider (`'ip'` of the payment start, Authorize.Net, First Data, PayPal Pro, iyzico refund and cancel), `orders.legal_acceptance` and `erp_audit_log.ip`. Before PR #14549 they read `REMOTE_ADDR`: behind Cloudflare every order and submission carried an edge address and providers got it as the buyer's.
- Test: `test_visitor_ip_records_and_payments_read_the_resolved_visitor` (`tests/visitor_ip_test.php`) refuses `REMOTE_ADDR` in those files.

## Does a job row print an "IP" label?
- No: `pg_dashboard_log_meta()` (`includes/dashboard/widgets.php`) prints "· IP <address>" only with an address, so a job's row never reads "… · IP".

Test: `tests/log_activity_ip_test.php` (no address on the command line, the peer without the firewall, both copies and the limit read the helper, no label without an address).
