---
name: picker-folder-zero-and-name-case
description: The picker leaves out files in no folder (ERP documents) and matches a stored file name without letter case (#13335)
module: picker
---

## Does a file kind list a file that is in no folder?
- No. Every file kind of `pg_picker_files_where()` takes `folder > 0` (#13335), as the channel kind already did.
- Why: an ERP document's kept PDF (invoice, waybill, e-document, reconciliation letter) is a `files` row with `folder = 0` and `attachment = 0` (`erp/archive.php`). No File Manager folder shows it and `get_file.php` serves it only with the ERP right.
- Symptom it fixed: a Manager or Designer saw those PDFs in All and in search and in the All row's total, and could pick one.
- Resolve reads with `pg_picker_resolve_files_where()`, which takes `folder > 0` too: a stored id of such a PDF is `missing`. Before, resolve told its name, size and address to a Manager or Designer (Recently used, a field).

## How is a stored file name matched to its file?
- Without letter case: `pg_picker_value_key()` keys a name kind's rows and values in lower case, an id kind by its number (#13335).
- Why: MySQL compares `files.name` without case, so the resolve read the row but looked it up under the stored spelling.
- Symptom it fixed: a hand-typed `Logo.PNG` (an old setting, a product import) for the file `logo.png` showed "File not found" and its warning although the site served the file. The stored value is kept as it is; the field shows the file's own name.

Related: picker-registry.md, core/volunteer-document-file.md
