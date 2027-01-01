---
name: form-limit-mail-held
description: A form submission whose typed e-mail address has used up its day (cfr) is stored and told to staff, and nothing goes to the address: what is held, fee forms, the staff note, flows (#19138)
module: custom_form
---

## What happens to a submission whose typed address is over its limit for the day?
- It is stored and staff are told (bell, administrator e-mail, support request). Nothing is mailed to, subscribed with or registered for the address. The visitor's own hourly limit (`cfi`) and the domain limit (`cfd`, off by default) still refuse.
- Not for a person signed in who sends the form with the confirmed address of their own account: nothing is held or counted (`form-limit-own-confirmed-address.md`).
- Before (#19138, PR #19693): a script that typed a customer's address three times closed every such form to that customer for the day; the enquiry was stored nowhere and nobody was told.

## Where is it decided?
- `pg_cf_address_limit_outcome()` (pure, `includes/fn/custom_form.php`): '' (room), `hold`, `paid`, `refuse`. `pg_cf_throttle_take()` hands the full `cfr` row back through its third argument instead of refusing; a caller without it (`email_address_proof.php`) is refused as before. A saved form finished by its sender counts here too: `pg_form_finish_address_held()`, only `hold`.

## What does `hold` leave out?
- The sender's e-mail (a watcher who is the sender too), the WhatsApp message, the double opt-in mail and group, the account of auto-registration, the offer code, the "form submitted" campaigns, satisfaction surveys, the support box's automatic answer (`X-Auto-Response-Suppress: All`).
- No new contact, so no `customer.created`, membership or volunteer application of a guest. A signed-in person's own contact, membership and private folder stay as they were: they belong to the account, not to the typed address.
- `form.submitted` carries `address_held: true` (also to webhooks); a flow's e-mail, SMS and WhatsApp boxes ask `ws_flow_address_held_line()` and end done with the reason.

## What about a form with a fee?
- Paid online, and no group, account or membership on the form: `paid`. The form's e-mails and the receipt go only once the money came, so nothing of them is held, and the form's campaigns start with them; surveys and flows on the submission are held.
- Offline payment, or a form that subscribes, registers or gives a membership: `refuse` with the limit's sentence, before anything is stored or charged. An offline order mails its receipt at once, and a payer must not be left without the account the fee is for.

## What does the visitor read?
- The form's own thank-you, the same words as with room left: an address that is used up reads like one that has an account already. So no shipped template's `confirmation_message` says an e-mail was sent (`tests/form_address_limit_test.php`). A site's own text is not changed.

## Where do staff see it?
- Edit Submitted Form, Summary, "Automatic e-mails: Held back …", read from the audit trail (`mail_held` on `submitted_form`, no address stored); it goes when a retention rule clears the trail.

## Can a script fill the table faster now?
- No: one visitor address stores 10 an hour whether it types one address or many (sandbox and test). A script behind a proxy missing from Trusted Proxies was never counted by `cfi`; there the fill time, the CAPTCHA and StopForumSpam hold it, as they did for a script with a new address each time.

Related: docs/memory/waf/form-submission-limits.md, docs/memory/designer/custom-form-mails.md, docs/memory/core/form-double-opt-in.md
