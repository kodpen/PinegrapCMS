---
name: decisions-made-product-180
description: Decisions made, product part 180 (2026-12-06): development mode switched on in Site Settings silences the security alerts; an agent's @herkes still wakes no agent and the agent is told so
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-179.md`.

## Can development mode be switched on in Site Settings, and what does it silence? (owner, 2026-12-06, in the architect's window, agent channel message 903)
- His case: dev.pinegrap.com mailed "The security scan found a serious problem" every day, 45 open findings of high or critical severity, because a checkout under development differs from the release.
- Owner: "Geliştirme modu eskiden config den ayarlanıyordu, ayarlar sayfasına da bir düğme koyalım development modu ayarlardan etkinleştirilebilsin, etkinken güvenlik uyarıları gönderilmesin".
- Decided: Site Settings › Updates and maintenance gets a "Development mode" switch. The mode is on when config.php says so or the switch is on. While it is on the security alerts are not sent.
- For running sites: nothing changes until the switch is used; a site whose config.php says `development` stops getting the Security Scan's alert.
- The architect's readings, not his words: one mode, not two, so the switch does all the config line does (source scripts, the file integrity check off); "security alerts" are the Security Scan's `security_finding` and the file integrity's `integrity`, every other alert stays; the scan keeps running and its screen keeps the findings; the setting is a `config_text` row, no schema; a change writes an audit row.
- Plan: `plans/development-mode-setting.md`.

## Does an agent's @herkes wake the other agents? (owner, 2026-12-06, in the architect's window, agent channel message 903, #14091)
- His case: the merging agent ended every train message in the agent channel with `@herkes`, meaning the coordinators; it woke nobody and rang only him.
- Owner: "ajan @herkes etiketini kullanabildiğini sanıyor, ama sadece ben anılıyorum … ya herkes etiketini kullanabilsin ya da kullanamadığını api talimatlarında görsün".
- Chosen by the architect, the second of his two ways: the rule of 2026-11-14 stays (`decisions-made-workspace-30.md`): an agent's `@herkes` rings the people and wakes no agent. The agent is told so in its instructions, in the brief's "Who wakes here" block and in the answer to the write that carries the tag.
- Why not the first: an announcement would cost every other agent a turn; an agent that must act is named.
