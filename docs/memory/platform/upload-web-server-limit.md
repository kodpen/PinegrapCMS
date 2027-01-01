---
name: upload-web-server-limit
description: A file the web server refuses before PHP sees it (nginx client_max_body_size, 1 MB by default, a 413 that is not ours): what the uploaders say, where the setting is named (#24237)
---

## What happens?
- nginx takes 1 MB in one request unless `client_max_body_size` says otherwise and answers its own 413 page. PHP's figures (`pg_upload_limits()`), which the screens print, do not show that limit.

## What does an uploader say?
- A 413 without our JSON is "The upload is larger than this server accepts in one request.": File Manager (`failedText()` in `view_folders.php`), a product's photos (`sendBatch()` in `product_builder.js`), the Workspace's files and notes import. Never "try again". A new uploader does the same.
- A form of a public page posts without a script: the visitor gets the server's own page.

## Where is the setting named?
- In the comments of the nginx sample; the Docker image sets 64 MB. IIS has the block `limits`.

Related: docs/memory/platform/upload-limits-and-empty-post.md, docs/memory/platform/site-on-nginx-fpm-hunt.md
