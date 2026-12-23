---
name: install-secure-settings
description: What a new installation starts with: Require Strong Password on, Password Hint off, the firewall in Monitor mode with Block unknown bots; the administrator's password rule; running sites keep theirs
module: install_first_day
---

## Which secure settings does a new installation start with?
- Require Strong Password on (`config.strong_password` 1), Password Hint off (`password_hint` 0), Enable Firewall on (`waf_enabled` 1) in Monitor mode (`waf_mode` `monitor`), Block unknown bots on (`block_unknown_bots` 1).
- Monitor mode records and refuses nobody; the site owner switches to Block mode on Site Settings › Firewall and HTTPS. The bot filter records only while its own switch is on, so it is on too.
