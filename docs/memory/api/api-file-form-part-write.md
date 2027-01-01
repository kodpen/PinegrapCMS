---
name: api-file-form-part-write
description: A file sent to an API route as a multipart form part, on the real write: what a handler may rely on, and where a member of a file group sent without parent_id goes
module: ws_file_groups
---

## What must a real write with a form part answer?
- The same as the same file in `content_base64`: `POST /workspace/channels/{id}/files` answers 201 with the message, and a send that fails leaves no message and no file.
