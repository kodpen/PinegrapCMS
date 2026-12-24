---
name: install-form-folders
description: The upload folders a design template names for its forms' file fields on a new site: why the installer's design step stores them after the design, and how an older site gets them
module: install_form_folders
---

## Where does a template's form keep what visitors upload?
- In the template folder its file field names (`props._cf.upload_folder_id`, `{{folder:<key>}}` in the template file): `posts` and `avatars` of the Social template, `public` or `private` of others. Publish stores it in `form_fields.upload_folder_id`.

## Why does the installer store them a second time?
- `pg_cf_sync_page_form()` keeps a folder only when the signed-in person may edit it (`check_edit_access()`). The installer's design step (`includes/install_design_template.php`) runs without a sign-in, so every file field was written with folder 0.
- `pg_install_form_folders_write()` runs right after `pg_design_template_install()`: it reads the saved form trees, takes each control's folder with the rows it was saved as (`_cf.ids`, page id => field id) and stores it on file fields that have none. A folder that does not exist is left out.
- The save's own check stays as it is: an operator still cannot choose a folder they may not edit.

## What did a visitor or the staff see before?
- What members sent lay in no folder in the File Manager (the "posts" folder stayed empty), and on a server that prints PHP warnings a signed-in member saw a placeholder instead of the picture (#19365).

## What about a site installed before?
- Publishing the page with the form once in the designer stores the folders (read in the code). Files sent earlier keep folder 0 until somebody moves them.

## How is it checked?
- `tests/install_form_folders_test.php`; sandbox: a new site with the Social template, five file fields with their folders, a photo and a profile picture stored in theirs.

Related: docs/memory/platform/design-template-install-at-setup.md, docs/memory/platform/form-upload-folder-fallback.md
