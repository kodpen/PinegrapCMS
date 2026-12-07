# The "In the panel" figures for /features: a real screen under a section's cards.
import html, json
E = lambda s: html.escape(s, quote=True)
def fig(key, url, title, text, alt, doc, pins, mob):
    p = ''.join('<span class="nx-real-pin" data-side="%s" style="--x:%s%%;--y:%s%%"><i></i><b>%s</b></span>\n' % (s, x, y, E(t)) for x, y, s, t in pins)
    return ('<figure class="nx-real">\n<figcaption class="nx-real-cap">\n<span class="nx-real-k"><i class="bi bi-window" aria-hidden="true"></i><span>In the panel</span></span>\n'
            '<h3>%s</h3>\n<p>%s</p>\n<a class="theme-inverse btn-subtle btn-sm rounded-pill" href="%s" role="button"><i class="bi bi-book" aria-hidden="true"></i><span>Read how it works</span></a>\n</figcaption>\n'
            '<div class="nx-real-win">\n<div class="nx-real-bar" aria-hidden="true"><span></span><span></span><span></span><em>%s</em></div>\n<div class="nx-real-pic" style="%s">\n'
            '<img class="dark" src="/feat-%s-dark.webp" width="2000" height="1162" loading="lazy" decoding="async" alt="%s">\n'
            '<img class="light" src="/feat-%s-light.webp" width="2000" height="1162" loading="lazy" decoding="async" alt="%s">\n%s</div>\n</div>\n</figure>\n') % (
            E(title), E(text), doc, E(url), mob, key, E(alt), key, E(alt), p)
F = {
 'workspace': fig('flow', 'yoursite.com/pinegrap/workspace_flows.php', 'A flow, drawn and checked before it runs',
    'Tasks, approvals and messages are boxes joined by arrows. The checker says when something is missing, and Try walks the draft from its start without sending, writing or keeping anything.',
    'The flow editor in the Pinegrap panel: a text review flow with a task, an approval and two ways out',
    '/workspace-cont#flows', [(68.6, 50.7, 'b', 'An approval with two ways out'), (88.2, 14.6, 'b', 'Try it before you publish')], '--mx:72%;--ma:1/1'),
 'api': fig('ai', 'yoursite.com/pinegrap/api_settings.php', 'Connecting Claude, step by step',
    "Every connected application has its own page with the addresses to copy. The compact address keeps the tools to five, and on an https site Claude connects in one step.",
    'The Connect tab of an application in the Pinegrap panel: the MCP address, the compact address and the Connect to Claude button',
    '/api#mcp-guide', [(56.3, 75.5, 'l', 'Five tools for AI assistants'), (56.3, 88.6, 'l', 'One step to Claude')], '--mx:100%;--ma:4/5'),
 'security': fig('sec', 'yoursite.com/pinegrap/settings_firewall.php', 'The Security Scan, as the site owner sees it',
    'Each finding says what was found, how serious it is and what to do next. The scan only reads: a planted file moves out of reach only when you press Quarantine.',
    'The Security Scan card in the Pinegrap panel with three findings, their severity and what to do',
    '/security#security-scan', [(92.3, 41.4, 'l', 'Severity and the reason'), (72.8, 46.4, 'r', 'What to do, in plain words')], '--mx:42%;--ma:1/1'),
}
json.dump(F, open('real-parts.json', 'w'))
open('real-frag.html', 'w').write(''.join(F.values()))
print({k: len(v) for k, v in F.items()})
