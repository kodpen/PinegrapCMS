---
name: record-address-change-sender
description: When a form record's e-mail address is changed, staff say whether the account that sent it keeps seeing it; the panel, the API, a bulk edit and an import
module: record_sender
---

## What happens when staff change the e-mail address of a form record?
- Architect (2026-12-25): staff say whether the account that sent the record keeps seeing it. The address is the connect-to-contact e-mail field (`form_fields.contact_field = 'email_address'`), the account `forms.user_id`.
- Edit Submitted Form draws "This account no longer sees the record" under the field, unticked, once the typed address differs (letter case, spaces and the spelling of the domain aside); the old address typed back takes it away. Only for whoever manages the form's records, never on the site's record page, and not when no living account sent the record: then the Account card gives it to one ([[record-given-to-an-account]]).
- The account is named with its contact's name for a person who may open the account (`pg_can_open_user()`), else by the user name alone.

## Where does the record go when it is ticked?
- `pg_record_sender_leave()`: to the one enabled account whose proven address is the new one (`pg_proven_email_address()`), else to no account (0). An address not proven yet gives its account nothing until it is proven.
- What goes with it (contact, followers, support request, unpaid fee order, IP address) and what stays: [[record-leaves-its-account-whole]].
- The account is not told, and its comments and files stay. The site log holds a line.
- The screen says what happened: the new address is the account's own, or the account manages the form or is the record's form editor, so it goes on seeing the record.
- The account posted with the tick is the one that was shown: a record that names another by now is left alone.

## What do the other doors do?
| Door | The sender |
|---|---|
| API `forms.submission_update`, MCP | `remove_sender`, refused without a new address in `values`; left out, the sender stays. The answer's `sender_removed` says whether it moved, `sender_failed` the part that failed, `fee_order` what became of the order |
| Workspace, assistant (`form`, update) | `remove_sender` beside `answers`; not on its own, and such a change has no Undo |
| Correcting records from a file, Find & Replace | stays, and both say so |
| A change of many records at once, a step of a flow | refuses `remove_sender`: the sender stays |
| The Preview, a restored revision over the API | stays |

## Who reads the sender after it moved?
- Read from the row each time, so they follow: "submitted by" in the lists and their search, one record per submitter, one answer per visitor, My submissions, the viewer filters, a draft's finish, the application result, comment badges and the submitter's comment mail (the record's address first).
- A paid fee order stays with the account it was written for: it is that account's payment. An unpaid one is ended.

Tests: `tests/record_sender_test.php`.

Related: [[record-leaves-its-account-whole]], [[comment-author-follows]], [[submitter-email-access]], [[form-item-view-edit-access]], [[submission-sent-over-ipv6]]
