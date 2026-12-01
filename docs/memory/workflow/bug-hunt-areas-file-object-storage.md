---
name: bug-hunt-areas-file-object-storage
description: Bug hunt of file and object storage (file_storage.php, object_storage.php, the Storage card): what it read, fixed and left
module: file_storage, object_storage
---

## Which area was read?
- The `file-object-storage` area of `bug-hunt-areas-15.md`: a file's bytes on the disk or in an S3-compatible store: the request's signature, an object that is missing, a delete, a path built from a name; the Storage card.
- Read: `includes/fn/object_storage.php` (settings, config errors, target and encoding, request, put/get/head/delete/list, multipart, presign, test), `includes/fn/aws_sign.php` (canonical path and query, header and query signing).
- Also: `includes/fn/file_storage.php` (switch, move and back walk, cache, readers, reconcile, orphan sweep), `includes/file_store_serve.php` and its part of `get_file.php`, `includes/fn/object_storage_health.php`, `pg_curl_run()` as the client uses it, the Storage card (`maintenance.php`, the storage part of `maintenance.save.php`), the System Status tile.

## What did it fix? (#12705)
- Two ticks of the general job moving the same file: the second deleted the object the first had marked, so the file was lost; now one tick at a time and a refused move keeps an object a row names (`platform/object-storage-move-lock.md`).
- The orphan sweep beside a move could delete an object a row was about to name; it now takes the same lock.
- The Storage card's group heading over the bucket fields was `lang('Bucket')`, the cash flow report's period key ("Dönem dilimi" in Turkish); now `lang('Storage bucket')` ("Depolama kovası").

## What did the screen check see?
- The Storage card on the sandbox, light, dark and 390 px, switched off and switched on with the Move files group: no layout shift, no overflow (page width 390), fields stack on the phone; the floating Save bar is the settings screens' own.

## What became an issue?
- #12711: switching "Use object storage" off, or changing endpoint, bucket or folder, while files are stored strands them (503 or the store's 404) and hides "Bring back"; the fix is in `maintenance.save.php`, held by #12683 that day.

## What was read and found clean?
- Signing: S3 paths encoded once (`normalize` off), query sorted and re-encoded, presign with `UNSIGNED-PAYLOAD`; rawurlencode leaves `~` alone since PHP 5.3, so PHP 7.1 signs as 8.x does.
- A missing object: HEAD and GET answer `not_found` or the service's code; delete of a missing object counts as done; a GET to a file deletes the half-written file.
- Multipart: 4xx not retried, a 200 completion with `<Error>` aborts; a body from memory always names its Content-Type.
- Keys: `files/<id>/<name>` with slashes and backslashes replaced; cache names keep only `[a-z0-9]` of the type; the move walk takes only names that are their own basename.
- Serving: a local file wins, then the cached copy at the row's size, then a 300 s presigned redirect; HTML, SVG and XML are attachments from the store.

## What was left as it is?
- The System Status tile counts the failures of the move direction only; a bring-back's failures show on the Storage card alone.
- A bring-back whose row was deleted meanwhile leaves the fetched file on the disk with no row.
