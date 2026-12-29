---
name: flow-mail-campaign-hunt
description: Bug hunt of a flow e-mail box sent as a campaign (2026-12-19): whole addresses in a page body, a plain body's footer, a group e-mail's values and start fields
---

## What was read?
- `includes/workspace/flow_mail_campaign.php` whole: sender, ^^fields^^, the record for a page, the page body, the footer, the group opt-out, the group box, its Try.
- Its callers: `ws_scheduled_do()` and `ws_scheduled_mail()` (scheduled.php), `ws_step_run()` and `ws_flow_box_try()` (steps.php), the flow save check (flows.php); `pg_mail_page_absolute_links()`, `replace_variables()` (fn/mail.php).

## What was fixed?
- A page body's protocol-relative (`//cdn…`), `tel:`, `sms:`, `data:` and `cid:` addresses got the site put before them (`https://site//cdn…`, `https://site/tel:…`): broken links and pictures. `pg_mail_page_absolute_links()` now leaves every address that names its scheme or host whole; campaign profiles share it.
- A quoted CSS `url('//cdn…')`, `url("https://…")` or an address after a space still got the site: the quote and spaces are now taken possessively (#16761). Tests: `tests/mail_page_absolute_links_test.php`, `tests/workspace_flow_mail_campaign_hunt_test.php`.
- A plain text marketing mail whose body held `<email_address_id></email_address_id>` (a visitor's words filled in by a value) was taken for a page: sent with no organization line and no preferences link. `ws_flow_mail_footer_waiting()`: only an HTML body carries the waiting footer.
- An e-mail to a contact group sent its `{{date}}`, `{{record}}` and the rest as written, while Try showed them filled. `ws_flow_mail_group_do()` now fills them as `ws_scheduled_do()` does (`ws_flow_mail_group_action()`, the run's context from `ws_step_run()`).
- An e-mail to a contact group sent a start value's `^^field^^` as written: the campaign job fills only the contact's fields. `ws_flow_mail_group_texts()` fills the start values once before the campaign is made and leaves `^^name^^`, `^^first_name^^`, `^^last_name^^` and their `[[…||…]]` blocks for each contact, also when a start value has one of those names (#16762).

## What read clean?
- Sender: line breaks and tabs become spaces, 100 characters; each address one valid address at publish; PHPMailer encodes a name with quotes or non-ASCII letters and strips CR/LF from headers.
- Who sets a sender or BCC: a role-3 flow has no e-mail box; a group box needs role below 3 at each run (`ws_flow_mail_group_refusal_for()`, the owner read fresh).
- Fields in an HTML page are escaped (`prepare_form_data_for_output()`), plain bodies stay plain.
- The record for a page is read with the owner's rights at send time; a received e-mail gives none.
- Opt-out is checked when the box runs, not when the run started: all-mail opt-out (`contacts.opt_in` of any contact with the address, which an unsubscribe turns off for all of them), İYS, bounces, the joined group's opt-out.
- A marketing mail's BCC gets a message of its own, without the person's preferences link and List-Unsubscribe headers, as a campaign's does (#16907, `core/campaign-bcc-copy.md`).
- Each address gets its own mail and its own signed preferences link; the group refuses BCC at save and publish; Try mails only the trier.

## What was left open?
- A `<head>` with attributes gets no base tag (`pg_mail_page_absolute_links()` matches `<head>` only); the absolute links still go in.

## What did a run on a sandbox show? (#22687)
- Good: a group's campaign made and sent by the job, one mail a contact with name, date and preferences link; opted-out contacts left out; a page body to the record's person, footer and BCC copy.
- Fixed: a page that ends in `output_error()` (a record page without its record) stopped the job's whole part. `pg_mail_page_drawn()` (`fn/mail.php`) turns it into that box's reason; automatic campaigns use it too, where it had ended the visitor's form submission in an error. Also a PHP error (#23442).
- A run about a submitted form gives the page `form_id`, so a record page draws that form.
