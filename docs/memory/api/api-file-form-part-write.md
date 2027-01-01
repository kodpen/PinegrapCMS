---
name: api-file-form-part-write
description: Form parts on the API: text that is not UTF-8 is 422 not_utf8 (was a 500), a name held on the disk, a send that breaks off, a group member without parent_id (#24228)
module: ws_file_groups, files
---

## Why did a form part answer `server_error` when the same file in JSON was posted?
- The words, not the file. `curl --form-string "text=…"` in a Windows shell sends Windows-1254 bytes (`workflow/windows-text-utf8.md`). With a person's tag in them (`<@user:7>`) the pattern of `ws_mentions_typed()` (`includes/workspace/refs.php`) gave `false` and the call ended in a TypeError; without a tag the message was posted with "?" for the letters. A JSON body is always UTF-8.
- Nothing was written: the fault came in `ws_message_send_check()`, before the dry run ends. A dry run with the same words failed too; one without them passed, which hid the cause.

## What does the API do with text that is not UTF-8?
- Architect (2027-01-01): a field with invalid UTF-8 is refused before anything is written, in a dry run too, never a server error. 422 with the field's name, code `not_utf8`, for every route: path, query and body, lists and their keys included (`api_value_is_utf8()` in `api_validate_collect()`, `api-field-errors.md`).
- The form part's own file name is refused on the part's field (`file`), unless a `name` is sent beside it, which takes its place (`api_form_part_name_error()`).
- A handler and what it calls may rely on UTF-8 in every declared parameter.

## What if the disk holds a file with no record under the name?
- The next free name is taken: `pg_file_name_free()` (`includes/fn/files.php`) asks `get_unique_name()` and then the files directory. Used by `ws_store_file_in()` (every file kept in a channel), a note's file, `POST /files` and `pg_pfu_place()` (an order's proof, a product form's upload).
- Before, a channel and a note refused it on every try ("The file could not be saved.", 500, while the dry run passed), and the other two wrote over the file.

## Does a send that fails leave a file?
- No. `ws_store_file_in()` and the note's store write the record with `pg_file_record_new()`, which removes the file when the record is refused. `ws_message_send_kept()` takes the file back when writing its message throws and no message carries it.

## Where does a file sent with `group` and no `parent_id` go?
- Where the group's first file stands: it answers what that one answers (`ws_file_group_parent()`), also when the group takes no more files. Before, it was posted alone in the main stream and the answer did not say why.
- With the `parent_id` of another message it is posted alone, `file_group` null. The id of another channel or discussion in the address is obeyed: the file is posted there, alone.
- A dry run's `detail.file_group` names the group it would join, null for none.

## How was it tried?
- Over HTTP on a sandbox, as an agent, an OAuth connection and a device: PNG, PDF and text, as a form part and as base64, and every route with a `form_file`.

Tests: `tests/file_kept_with_its_message_test.php`, `tests/api_field_errors_test.php`. Related: docs/memory/api/api-file-endpoints.md, docs/memory/platform/file-record-or-no-file.md
