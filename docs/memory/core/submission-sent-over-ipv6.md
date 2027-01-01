---
name: submission-sent-over-ipv6
description: Whose a submission without visitor address and contact is (IPv6, or entered in the panel): erasure and export ask one rule; a staff account's are named, not erased (#19681)
module: privacy_own_forms
---

## Why does a submission from the site have no address?
- `forms.ip_address` is filled with `IFNULL(INET_ATON(?), 0)`, which knows IPv4 only: a visitor on IPv6 is stored as 0, as a record entered in the panel or imported is. There `user_id` is the member of staff, whose own data the record is not.
- Until PR #19872 a submission found by account alone counted only with an address, so the erasure left a member's IPv6 submission on the site and the export did not hold it.

## Who decides now?
- The account (`includes/fn/privacy_own_forms.php`). `pg_privacy_member_accounts()`: an account that has no right to form records (User role, `user_manage_forms` no: `validate_forms_access()`) and never had one cannot have entered a record in the panel. What it sent without a contact is its own.
- "Never had": no audit trail line of the account shows a role above User or the forms right on either side, and it is not the last editor of somebody else's record (its form editor apart). The second is for rights taken away before the trail began (2026.11.0) or trimmed from it. Rights older than both are not known.
- A record naming a contact is that contact's, as before.
- One sent or saved for somebody else can have no contact: a form saved for later, and one whose address had used up its day (`waf/form-limit-mail-held.md`). There the first name answered decides, against the account's contact (`pg_privacy_forms_for_another()`): the other person stands under "Who is meant?" and the record goes only with them. Before, erasing a parent's account deleted it with the files, and nobody was told.

## And an account that is or was staff?
- Architect (2026-12-24): not decided for them. Their submissions without contact and address are counted (`pg_privacy_unsure_forms()`), named with a link to Submissions searched for the user name, and never erased by themselves.
- Where: a card "Submissions to look at yourself" on Personal data erasure and Personal data export; a notice in the Answer tab of a privacy request; `unsure_forms` with a `note` in the JSON file and a line in the PDF. After the erasure the account is gone, so nothing leads to them.
- The list has no filter for a missing contact or address: the link shows every submission that names the account.

## Who reads the address of a form, and what does 0 mean there?
| Reader | 0 means |
|---|---|
| `pg_privacy_erase_scope()`, `pg_privacy_export_forms_where()` | ask the account |
| `_pg_privacy_form_rows()` (people who share an address) | ask the account |
| `pg_privacy_rule_one()`, forms rule (whose open orders hold the record) | ask the account, by its row and the trail only: the third look reads the whole table |
| `pg_comment_author_sql()` (who follows an own topic) | not an author: keeps the submitter e-mail |
| `pg_visitor_ip_clear_sql()` | the `visitors` table, nothing left to clear |
| Submissions list, its search and export, Edit Submission | no address shown |

- `pg_comment_author_sql()` stays: its mark says that authors up to a record were made followers. An author it began to know below the mark would count as one who stopped following, and hear nothing.
- A record whose account was taken off it has 0 as well (`core/record-leaves-its-account-whole.md`).

## Is a new submission tied to the sender?
- One staff type in: to the customer they confirm (`ui/submission-for-the-customer.md`). From the site, to the sender's contact, when the account has one: `custom_form.php` writes `forms.contact_id` for a form without contact fields too, and did before. Without a contact nothing in the row says "site" without a new column, so the account decides.

Tests: `tests/privacy_own_forms_test.php`

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md, docs/memory/designer/comment-author-follows.md
