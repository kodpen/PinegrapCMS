---
name: assistant-reach-census-contact-file
description: Census AR2, contact and file: Edit Contact (groups, photo, affiliate) and the file window (rename, design flag, office files, SVG) parts no kind writes
---

## Contact: what does the kind already change?
- `contact`: every text column of `pg_contact_form_text_columns()` (names, company, both addresses, phones, e-mail, website, lead source, description, member ID), tax number and office, opt-in, expiration date; create and delete.

## Contact: what does Edit Contact change that the kind does not?
- Contact groups: `pg_contact_form_save_groups()` (`includes/forms/contact_form.php`), after `pg_contact_form_problem()`, which keeps a user-role person (3) from unticking every group of theirs; a group filled by rules has no switch and stays. No kind adds a contact to a group.
- Photo: `file_id` and `image` (the picture card, `pg_contact_form_picture_card()`), set from the picker.
- Affiliate, where the program runs: `pg_contact_form_affiliate_columns()` (approved, code, name, commission rate); an approval gets a key code by `pg_contact_form_affiliate_key_code()` and `affiliate.approved`.
- Paraşüt contact id (`parasut_contact_id`).
- "Allow again" on the suppressed badge: `pg_mail_bounce_allow_contact()`.
- Opt-in for the address: a switch moved on the screen gives every contact of that e-mail the same state by `pg_contact_form_sync_opt_in()`; the kind writes the one contact.

## Contact: how is it written?
- `pg_contact_form_columns()` builds the row, then one `UPDATE contacts` inline in `edit_contact.php`, the audit line and the groups. A new field can reuse the builder; the write is not a function.

## File: what does the kind already change?
- `file`: description, folder, and the words of a text file; a new picture saved from a canvas. Its name stays out: it is the file's address.

## File: what does the file window change that the kind does not?
- All in `pg_explorer_handle_file_save()` (`includes/explorer/handle_file_window.php`), one request:
- Name (rename): `pg_file_save_name()`, refused by `pg_upload_name_blocked()` and for a withheld file (`pg_file_withheld()`); then `pg_file_rename_follow_settings()` keeps the site's pictures in Site Settings pointing at it.
- Design flag: `pg_explorer_file_save_design()`, a designer or an administrator only (role 1 or 0); a design CSS file's Theme switch by `pg_explorer_file_save_theme()`.
- A spreadsheet's cells and a Word document's paragraphs: `pg_office_xlsx_save()`, `pg_office_docx_save()` (`platform/office-docx-overview.md`).
- An SVG turned into PNG, JPEG or WebP, in place or as a copy (`pg_explorer_svg_raster_decode()`).
- A picture's pixels (crop, rotate, filters) go through the Artifact Canvas, not this window; rotate and optimize are File Manager actions (`handle_files_media.php`).
- A file has no access of its own: its folder's (`handle_folder_access.php`), as a page's.

Related: docs/memory/workspace/assistant-reach-census.md
