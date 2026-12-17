---
name: volunteer-documents-hunt
description: Bug hunt of volunteer documents (2026-12-17, #16127): the upload, get_file.php's volunteer door, the validity readers, the profile drawer, erasure; two faults fixed, what read clean, what was left
module: volunteer_documents
---

## What was fixed?
- The Applications tab's Documents pill read "Missing" for good when a role's kind ended in a space (the 60-character cut of `pg_volunteer_list_text()` can leave one). The upload stores the kind trimmed, the fit rule trims both sides, but `pg_volunteer_documents_state()` compared the trimmed document kind with the untrimmed programme kind. It now trims the kind first (`tests/volunteer_programmes_test.php`).
- The profile drawer (`edit_volunteer_programme.php`) showed an expired document as "Valid until" a past day beside the Missing pill. It now reads "Expired on …", as the volunteer's own page does (`core/volunteer-self-view-hunt.md`). A kind with no space in it ran over the date in the 8rem label column; the label wraps now.

## What read clean?
- Upload (`includes/fn/volunteer_documents.php`, `volunteer.php`): form token checked before any action, both on the signed page and from My Account; the kind only from the programme's list; a past or unreal date refused.
- Upload file: the size cap from `upload_max_filesize` and `post_max_size` (`pg_upload_limits()`), never above 10 MB; extension list without SVG or HTML, the blocklist, first bytes matched to the extension; a stored name made of the volunteer id and random hex, so a Turkish or odd file name never reaches the disk; a failed second write removes the file and its row; a volunteer who left cannot upload (`pg_volunteer_self_load()`).
- Tried on a sandbox: a PDF named `Nüfus cüzdanı.PDF` was saved; the file opened 200 (`application/pdf`, `private, no-store`, `nosniff`) in the session of the live link; another session was sent to sign in; after a new "Send sign-up link" the old session was sent to sign in; a guessed name answered 404.
- `pg_volunteer_document_access_verdict()`: roles 0-2, the coordinators, the volunteer by contact, a live signed link; nothing else.
- Validity: the fit rule (`pg_volunteer_document_valid()`, to the shift's last day), the notices job (only the newest document of a kind, from 30 and 7 days before), the drawer's dates, `date()` in the site's time zone set by `init.php`.
- Erasure and the retention rule for volunteers who left take the documents' `files` rows and unlink the files (`privacy.php`, `privacy_retention.php`).

## What was left?
- The `doc_full` answer asks the volunteer to have the coordinator remove an old document, but no screen removes one; only erasure does. Whether coordinators get a Remove, or the sentence changes, is a product question.
- There is no approve or reject of a document: an upload counts at once (`core/volunteer-document-upload.md`).

Related: docs/memory/core/volunteer-document-upload.md, docs/memory/core/volunteer-document-file.md, docs/memory/workflow/bug-hunt.md
