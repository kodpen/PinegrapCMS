---
name: bug-hunt-areas-flow-mail-campaign
description: Bug hunt of the flow e-mail box sent as a campaign (2026-12-08): one footer fix, what read clean, what is left
---

## Which area was it?
- A flow's e-mail box sending as a campaign: `includes/workspace/flow_mail_campaign.php`, its callers in `ws_step_run()` and `ws_flow_box_try()` (steps.php) and `ws_scheduled_do()` / `ws_scheduled_mail()` (scheduled.php), the canvas's `emailFields()`, `emailSenderFields()` and `emailGroupFields()` (workspace_flow.js). Rules: `workspace/workspace-flows-email-campaign.md`, `workspace-flows-email-group.md`, `workspace-flows-email-record-person.md`.

## What was fixed?
- A marketing mail's footer lost or broke text of the organization's name or address: it was put before `</body>` with `preg_replace()`, so a `$1` was dropped and a `\0` put a second `</body>` inside the footer. Both footers (a page body's in `ws_flow_mail_page_html()`, the HTML one of `ws_flow_mail_unsubscribe_footer()`) now go in with `ws_flow_mail_before_body_end()`, as written, before the last `</body>`. Test: `test_workspace_flow_mail_campaign_footer_kept_as_written`.

## What was read and found clean?
- Sender: kept as single lines, each address checked, a group refusing BCC at save and publish; the From name alone keeps the site's address.
- ^^fields^^: start values first, then the contact's names, filled after the `{{values}}`; an HTML body escapes them (`prepare_form_data_for_output()`). A null start value left out is tested on purpose.
- Page body: the record given with the owner's rights, base tag, absolute links, `?t=` codes only for marketing, the preferences placeholder filled per address.
- Group: one campaign per run, none at count 0 or with no recipient, the role and group checked at each run, commercial only to opted-in contacts; Try mails only the trier under the hourly limit and says what a run would do.
- Opt-out of the group a run joined: checked for a marketing mail to the record's person, at run and on Try.

## What is left?
- A box's BCC on a marketing mail to the record's person gets the recipient's signed preferences link and List-Unsubscribe headers. Campaign profiles with a BCC send the same, so it is not changed here.
- A group box does not fill ^^fields^^ from the run's start values (only the campaign job's contact fields); the canvas offers only the recipient's fields, so no user meets it today.
- Not verified: no run on a database or sandbox; the fix is a pure function with its test.
