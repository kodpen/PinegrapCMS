---
name: update-channel-sends-line
description: The line under Update channel that says what license and update checks send Kodpen: its wording, the true list it is written from, why it says what is not sent
---

## Where is the line?
- Site Settings › Updates and maintenance › Update Channel, under the Stable / Beta choice (`includes/settings/maintenance.php`), above the problem report's question.

## What does it say?
- "License and update checks send Kodpen only this: the site's Hostname, the server's IP address, the license key, the edition, the update channel and four version numbers (the software, PHP, the database server, the web server). Apart from these, nothing from your database or your files is sent." (#15398, issue #15397)
- Turkish: "Lisans ve güncelleme denetimleri Kodpen'e yalnızca şunları gönderir: sitenin Sunucu Adı, sunucunun IP adresi, lisans anahtarı, edisyon, güncelleme kanalı ve dört sürüm numarası (yazılım, PHP, veritabanı sunucusu, web sunucusu). Bunların dışında veritabanınızdan ve dosyalarınızdan hiçbir şey gönderilmez."

## Why this wording?
- The old line ended in "… the database and the web server", which the owner read (2026-12-13) as if the database and the files were sent. The new line names version numbers and says what is not sent.
- The owner's approved list lacked the license key, the edition and the update channel; the calls send them, so the list was corrected, since the line must be true.
- "Apart from these": the Hostname, the license key and the channel are settings read from the database, and the edition from `data/config.php`.

## What do the two calls actually send?
- Every call (`pg_vendor_api_options()`): `X-Pinegrap-Site` (the Hostname setting) and `X-Pinegrap-Env` (edition, PHP, database server, web server software up to its first space or `(`, update channel: [[vendor-api-client]]); User-Agent `Pinegrap`. The IP address is the connection's own, not a field (a proxy's when one is set).
- License check (`POST /licenses/verify`, `pg_license_v1_options()`): `Authorization: Bearer <license key>`; body `version` (the software's) and `channel`.
- Update check (`GET /releases/latest`, `pg_vendor_release_path()`): query `channel` and `from` (the software's version). The manifest, signature and package downloads send the same headers and nothing more.

## What keeps the line true?
- `tests/update_channel_sends_line_test.php` holds the `X-Pinegrap-Env` fields and the license body to this list: a new field fails it, and the line is reworded with the field.
