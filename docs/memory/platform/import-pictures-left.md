---
name: import-pictures-left
description: Content import: how large a fetched file may be (its own 64 MB, not PHP's upload limit), a text with more pictures than one step holds, what the report says of pictures left at the old address
module: importers
---

## How large may a fetched file be?
- 64 MB (`PG_IMPORT_MEDIA_MAX`), whatever PHP's `upload_max_filesize` and `post_max_size` say: the server fetches the file itself.
