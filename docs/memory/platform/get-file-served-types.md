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

## How is a .svgz sent?
- As `image/svg+xml` inline with the sandbox policy, and since #16239 with `Content-Encoding: gzip` when its bytes start with the gzip mark (`pg_http_content_encoding()`, `includes/http_range.php`). Before, a browser read the compressed bytes as XML and drew nothing, in a page's `<img>` too. A .svgz saved uncompressed is sent as stored. The object store path still sends it as an attachment (`object-storage-active-types.md`).

Pinned by `tests/get_file_types_test.php`.

Related: docs/memory/platform/object-storage-active-types.md, docs/memory/platform/file-name-comma.md
