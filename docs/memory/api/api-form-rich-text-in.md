---
name: api-form-rich-text-in
description: Rich text answers sent through POST /forms/{id}/submissions and its update (sanitised, {path} folded, html limit, what was removed), author_user_id, the Status field written as sent, the record's url
---

## What happens to a rich text answer?
- A text area with `wysiwyg` on takes HTML (`rich_text` in the field list, `api/api-form-facts.md`). `api_form_html_answer_in()` runs `pg_sanitize_rich_text()` with the visitor profile, as `custom_form.php` does for a visitor (staff on the panel screen are not filtered, an API caller is), then writes the site's own addresses (`api_form_site()`: the configured scheme, https and http on `HOSTNAME_SETTING` + `PATH`, and the relative `PATH`) as `{path}`. Reading expands `{path}` again (`api_form_value_out()`). Before this the create stored the HTML unfiltered with a 10000 limit, and the update refused nothing but wrote it as `standard` text.

## Who is the author, and what may an update write?
- `author_user_id` (create only, optional): an enabled user with role < 3 or the forms right (`api_form_author_is_staff()`, the forms scope's own rule), checked before the rehearsal stop; it becomes `forms.user_id` (the byline's submitter), and `last_modified_user_id` stays the key's owner. Default: the owner.
- The update writes every field the create writes (`api-form-submission-writes.md`). A collection's Status field is written as sent among its option values, so a post is published in one call (owner, `workflow/decisions-made-product-36.md`). A rich answer is stored with `form_data.type = 'html'`.

## What does a write say the filter removed?
- `removed` on the answer of the create and the update (object `FormSubmissionWritten`), and in the rehearsal's `detail`: a list of `{field, tags, attributes, images}`, one entry per field the filter took something from, empty when nothing (#12583).
- `tags` and `attributes` are lists of `{name, count}`: a tag dropped with its content or unwrapped, an attribute removed; a `style` that lost some declarations counts as `style`; a link's `rel` is replaced, not counted. `images` counts images from another host. Never the removed text.
- The counts come from the sanitiser itself: `pg_sanitize_rich_text($content, $profile, &$removed)` fills them, `api_form_removed_entry()` (pure) turns them into an entry.
- Every FormSubmission carries `url`, the record's address on the site (`api_form_submission_url()`: complete records only, the page from `api_form_record_page()`), null when no public page shows the form's records.

## How does a picture get into a post?
- `POST /files` with `form_id` (also needs `forms:read`, the form under the forms folder rule, 404 outside): images only (`api_files_picture_types()`: jpg, jpeg, png, gif, webp), the same size limit and upload cap as any API upload (`api_files_size_limit()`, `pg_image_upload_cap_apply()`). Filed in `api_form_picture_folder()`: the upload folder of the form's own file upload field, the `rss_field = 'media'` field first, then form order, public folders only (a published post's picture must load for every reader); else the applications' folder (`api_upload_folder_id`). `files.attachment` stays 0, so the file is served to everyone.
- The client puts the File's `url` in an `<img src>` of the rich text answer; the visitor profile keeps an image on the site's host and `api_form_html_answer_in()` stores it as `{path}<name>`, as the page stores its own pictures. An image on another host is removed.

Tests: `tests/api_forms_test.php`.
