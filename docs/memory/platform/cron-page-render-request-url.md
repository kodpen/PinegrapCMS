---
name: cron-page-render-request-url
description: Which cron jobs define REQUEST_URL before they draw a page as an e-mail, and why a job without it died on a custom form.
---

## Why must a cron job define REQUEST_URL before it renders a page?
Run from cron there is no request, so `init.php` defines no `REQUEST_URL`.
A page holding a custom form (the starter footer's newsletter form counts)
reads it for the form's hidden `send_to`; in PHP 8 the undefined constant is
a thrown Error, so the job died there: later rows were not handled and the
job was not recorded as run (`pg_cron_ran()` never reached).

## What is the guard and where does it go?
`if (!defined('REQUEST_URL')) { define('REQUEST_URL', defined('PATH') ? PATH : '/'); }`
after `init.php` and the job's gate, before the first work that can render a
page, mailed pages included (order receipts, `get_page_content()` with
`$email = true`). A web run already has it, so the guard does nothing there.

## Which jobs have it?
- `update_search_index.php`, `seo_analyze_job.php`, `seo_a11y_job.php`,
  `search_audits_run.php` (page renders; `scheduled-jobs-command-line-render.md`).
- `recurring_payment_job.php`: before the renewals (receipts) and the
  disabled profile's e-mail page. Issue #15168.
- `workspace_recurring_job.php` and `job.php`: a scheduled flow's e-mail
  action may send a page (`ws_scheduled_do()`); `job.php` also covers the
  jobs it dispatches in process.
- `membership_job.php`: the expiration warning page (PR #15167).
Tests: `tests/cron_page_render_request_url_test.php`,
`tests/membership_job_test.php`.

## What must a new job do?
A new job that renders or mails a page adds the guard and names its file in
the test above.
