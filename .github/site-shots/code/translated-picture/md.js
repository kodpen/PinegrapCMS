/* Docs page HTML -> Markdown for AI agents (pinegrap.com). Run in a pinegrap.com tab:
   PGMD.page(slug) fetches https://pinegrap.com/<slug> and returns {slug, title, desc, md, sections}. */
window.PGMD = (function () {
    var SITE = 'https://pinegrap.com';
    var SKIP = { SCRIPT: 1, STYLE: 1, BUTTON: 1, DIALOG: 1, SVG: 1, svg: 1, IMG: 1, PICTURE: 1, VIDEO: 1, CANVAS: 1, TEMPLATE: 1, NOSCRIPT: 1, FORM: 1, INPUT: 1, SELECT: 1, TEXTAREA: 1 };
    var slug = '';

    function abs(href) {
        if (!href) { return ''; }
        if (href.charAt(0) === '#') { return SITE + '/' + slug + href; }
        if (href.charAt(0) === '/') { return SITE + href; }
        return href;
    }
    function ws(t) { return t.replace(/\s+/g, ' '); }
    function inline(node) {
        var out = '';
        node.childNodes.forEach(function (c) {
            if (c.nodeType === 3) { out += ws(c.nodeValue); return; }
            if (c.nodeType !== 1 || SKIP[c.tagName]) { return; }
            var t = c.tagName;
            if (t === 'I' && /\bbi\b/.test(c.className)) { return; }
            if (c.getAttribute('aria-hidden') === 'true') { return; }
            var inner = inline(c);
            if (t === 'STRONG' || t === 'B') { out += inner.trim() ? '**' + inner.trim() + '**' : ''; }
            else if (t === 'EM' || t === 'I') { out += inner.trim() ? '*' + inner.trim() + '*' : ''; }
            else if (t === 'CODE' || t === 'KBD' || t === 'SAMP') { var s = c.textContent.replace(/\s+/g, ' '); out += s.indexOf('`') >= 0 ? '`` ' + s + ' ``' : '`' + s + '`'; }
            else if (t === 'A') { var h = abs(c.getAttribute('href')); out += h && inner.trim() ? '[' + inner.trim() + '](' + h + ')' : inner; }
            else if (t === 'BR') { out += '  \n'; }
            else { out += inner; }
        });
        return out;
    }
    function cell(td) { return inline(td).replace(/\|/g, '\\|').replace(/\s*\n\s*/g, ' ').trim(); }
    function table(tbl) {
        var rows = Array.prototype.slice.call(tbl.querySelectorAll('tr'));
        if (!rows.length) { return ''; }
        var cap = tbl.querySelector('caption');
        var head = rows[0].querySelectorAll('th').length === rows[0].children.length ? rows.shift() : null;
        var cols = Math.max.apply(null, rows.concat(head ? [head] : []).map(function (r) { return r.children.length; }));
        var line = function (cells) { var a = cells.slice(); while (a.length < cols) { a.push(''); } return '| ' + a.join(' | ') + ' |'; };
        var out = [];
        if (cap && cap.textContent.trim() && !/visually-hidden/.test(cap.className)) { out.push('*' + ws(cap.textContent).trim() + '*', ''); }
        out.push(line(head ? Array.prototype.map.call(head.children, cell) : new Array(cols).fill('')));
        out.push(line(new Array(cols).fill('---')));
        rows.forEach(function (r) { out.push(line(Array.prototype.map.call(r.children, cell))); });
        return out.join('\n');
    }
    function list(el, depth) {
        var out = [], n = 1, ordered = el.tagName === 'OL';
        Array.prototype.forEach.call(el.children, function (li) {
            if (li.tagName !== 'LI') { return; }
            var text = '', subs = [];
            li.childNodes.forEach(function (c) {
                if (c.nodeType === 1 && (c.tagName === 'UL' || c.tagName === 'OL')) { subs.push(list(c, depth + 1)); }
                else if (c.nodeType === 1 && (c.tagName === 'P' || c.tagName === 'DIV')) { text += ' ' + inline(c); }
                else if (c.nodeType === 1 && c.tagName === 'PRE') { subs.push(fence(c).split('\n').map(function (l) { return '  '.repeat(depth + 1) + l; }).join('\n')); }
                else if (c.nodeType === 1 && c.tagName === 'TABLE') { subs.push(table(c)); }
                else { var tmp = document.createElement('span'); tmp.appendChild(c.cloneNode(true)); text += inline(tmp); }
            });
            out.push('  '.repeat(depth) + (ordered ? (n++) + '. ' : '- ') + text.trim().replace(/\s*\n\s*/g, ' '));
            subs.forEach(function (s) { out.push(s); });
        });
        return out.join('\n');
    }
    function fence(pre) {
        var code = pre.textContent.replace(/\s+$/, '');
        var lang = ((pre.querySelector('code') || pre).className.match(/language-(\w+)/) || [])[1] || '';
        return '```' + lang + '\n' + code + '\n```';
    }
    var INLINE = { A: 1, SPAN: 1, STRONG: 1, EM: 1, B: 1, I: 1, CODE: 1, KBD: 1, SAMP: 1, BR: 1, SMALL: 1, SUB: 1, SUP: 1, ABBR: 1, MARK: 1, TIME: 1, Q: 1, CITE: 1, U: 1, S: 1, DEL: 1, INS: 1, LABEL: 1 };
    function block(node, out) {
        var run = document.createElement('span');
        function flush() { var s = inline(run).trim(); if (s) { out.push(s); } run = document.createElement('span'); }
        node.childNodes.forEach(function (c) {
            if (c.nodeType === 3) { run.appendChild(c.cloneNode(true)); return; }
            if (c.nodeType !== 1 || SKIP[c.tagName]) { return; }
            if (c.getAttribute('aria-hidden') === 'true' || c.tagName === 'NAV' || /\bvisually-hidden\b|\bdocs-toc\b|\bd-none\b|\bnx-md\b|breadcrumb/.test(c.className)) { return; }
            var t = c.tagName;
            if (INLINE[t]) { run.appendChild(c.cloneNode(true)); return; }
            flush();
            var m = t.match(/^H([1-6])$/);
            if (m) { var txt = inline(c).trim(); if (txt) { out.push('#'.repeat(+m[1]) + ' ' + txt); } return; }
            if (t === 'P' || t === 'FIGCAPTION' || t === 'SUMMARY') { var p = inline(c).trim(); if (p) { out.push(p); } return; }
            if (t === 'UL' || t === 'OL') { var l = list(c, 0); if (l.trim()) { out.push(l); } return; }
            if (t === 'TABLE') { out.push(table(c)); return; }
            if (t === 'PRE') { out.push(fence(c)); return; }
            if (t === 'HR') { out.push('---'); return; }
            if (t === 'BLOCKQUOTE') { var q = []; block(c, q); out.push(q.join('\n\n').split('\n').map(function (x) { return '> ' + x; }).join('\n')); return; }
            if (t === 'DL') {
                Array.prototype.forEach.call(c.children, function (d) {
                    var dt = d.tagName === 'DT' ? d : d.querySelector('dt'), dd = d.tagName === 'DD' ? d : d.querySelector('dd');
                    if (d.tagName === 'DT') { out.push('**' + inline(d).trim() + '**'); }
                    else if (d.tagName === 'DD') { out.push(inline(d).trim()); }
                    else if (dt) { out.push('**' + inline(dt).trim() + '**: ' + (dd ? inline(dd).trim() : '')); }
                });
                return;
            }
            block(c, out);
        });
        flush();
    }
    function wrap(c) { var w = document.createElement('span'); w.appendChild(c.cloneNode(true)); return w; }
    function tidy(md) { return md.replace(/[ \t]+\n/g, '\n').replace(/\n{3,}/g, '\n\n').trim() + '\n'; }

    async function page(s) {
        slug = s;
        var html = await fetch('/' + s + '?md=' + Date.now(), { cache: 'no-store' }).then(function (r) { return r.text(); });
        var d = new DOMParser().parseFromString(html, 'text/html');
        var art = d.querySelector('article.docs-content') || d.querySelector('main');
        var title = (art.querySelector('h1') || d.querySelector('title')).textContent.trim().replace(/\s+/g, ' ');
        var meta = d.querySelector('meta[name=description]');
        var desc = meta ? meta.getAttribute('content').trim() : '';
        var sections = Array.prototype.map.call(art.querySelectorAll(':scope > section[id]'), function (sec) {
            var h = sec.querySelector('h2,h3');
            return { id: sec.id, title: h ? h.textContent.trim().replace(/\s+/g, ' ') : sec.id };
        });
        var out = [];
        block(art, out);
        var body = tidy(out.join('\n\n'));
        // The page's own h1 opens the body; put the source line under it.
        var lines = body.split('\n');
        var src = '> Source: ' + SITE + '/' + s + ' · Pinegrap 2026.11.0 documentation, Markdown for AI agents. Index: ' + SITE + '/llms.txt';
        if (/^# /.test(lines[0])) { lines.splice(1, 0, '', src); } else { lines.unshift('# ' + title, '', src, ''); }
        return { slug: s, title: title, desc: desc, sections: sections, md: tidy(lines.join('\n')) };
    }
    return { page: page };
})();
