---
name: signed-update-hunt
description: Bug hunt of an honest site taking a release that carries two signatures, in the panel and through the Download Assistant
module: update, update_download, slh_dsa
---

## What was checked?
- The way from "a new version is out" to "you are on the new version": `update.php`, `update_download.php`, `slh_dsa.php`, `panel/software.php`, `download_assistant.php`.
