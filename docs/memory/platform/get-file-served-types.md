---
name: get-file-served-types
description: Which content type get_file.php sends a stored file with, inline or as a download; .json and .webmanifest are shown in place since #13082
---

## How does get_file.php pick the content type?
- From the file name's extension in the `$mimetype` map. A type other than `application/octet-stream` is sent inline (`pg_http_content_disposition(…, true)`); an extension the map does not know, or one mapped to octet-stream, is sent as an attachment (a download).
- The object store path uses the same map for the stored type and its disposition.

## Why are .json and .webmanifest in the map?
- A web app manifest uploaded to Files came back `application/octet-stream` with `Content-Disposition: attachment` on the first live beta site, so a browser could not read it by its address. Since #13082: `json` is `application/json`, `webmanifest` is `application/manifest+json`, both inline. The file window already opened both as text (`pg_explorer_editable_formats()`).
- Neither gets the `Content-Security-Policy: sandbox` header: that is for the types a browser runs as a document (HTML, XHTML, SVG, XML, XSL), and JSON is never run.

Pinned by `tests/get_file_types_test.php`.

Related: docs/memory/platform/object-storage-active-types.md, docs/memory/platform/file-name-comma.md
