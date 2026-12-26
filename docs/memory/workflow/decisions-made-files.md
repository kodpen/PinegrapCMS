---
name: decisions-made-files
description: Decisions list, files part: form files no view shows stay refused; RSS media counts as shown with its record; folders and files live in the File Manager; chat attachments open only for the sides
---

## Where do these come from?
- Owner answers on file access; the list's rules: `decisions-made.md`.

## Which file refusals stay as they are?
- Submitted-form files (owner, 2026-10-27, #1989): a file with `files.attachment = 1` whose record no view shows (the views deleted or in the recycle bin) stays refused in a public folder too: 403 for a sub-resource fetch, the sign-in screen for a page opening (`get_file.php`, `waf/waf-subresource-sign-in-fetches.md`). No fallback to the folder's permission, because a form upload may be a CV or an identity scan in the default public upload folder. A site that uses such files as page images turns `attachment` off for them. A "missing fallback" finding here is not a finding.
- RSS media uploads (#2483, 2026-10-27, owner-confirmed 2026-10-28; issue #2191): when a public widget or classic view shows a record, the form's `rss_field = 'media'` upload counts as shown too (`pg_record_file_view_grants()`, `get_file.php`), so the feed enclosure and `og:image` of a public record open to anonymous visitors. The fallback: og:image and the RSS enclosure skip any upload an anonymous visitor cannot open, so a feed never links a 403. The rule above (a record no view shows) is unchanged.
- Exception to #2483 (Owner (2026-12-25): poll 524): an RSS media upload for office use only does not count as shown with its record; it opens to a visitor only where a page prints the field by name (`pg_record_file_media_open()`). Reason: the software no longer publishes such a field's address as the record's picture ([[record-texts-visitors-may-read]]).
- With that exception: staff who may read the field open it as before; a site that shows the file by its address elsewhere takes the mark off the field. Every other media field keeps #2483.

## Why are there no folder screens and no classic files list? (owner, 2026-11-01, #4889)
- The File Manager does their work: the folder screens (`add_folder.php`, `edit_folder.php`) and the classic files list (`view_files.php`) are retired and in `clean_up.php`, and its menu panel carries no Create Folder, Upload or Create File links, only the tree. The root folder's name and the site's default page styles are set in the explorer. Not a lost screen or a missing menu entry; what the explorer does not show is listed in `ui/file-manager-replaces-folder-and-file-screens.md`.
- Panel chat attachments (#5973): a file referenced by `chat_messages.attachment_file_id` opens only for a signed-in side of that conversation or a role-0 administrator, served `private, no-store`; anyone else is refused as a submitted-form file is (#1989), whatever the folder's permission; copies already in a shared cache fall out within the week. Owner (2026-11-02 night) delegated the question to the architect; decided with the recommended option. Reason: staff conversations may carry personal data, the #1989 principle.
