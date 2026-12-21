/* PGC.run(tree, edits): find the deepest node whose whole text is "old" (inside section id, when given) and set it to "new"; null removes the closest ancestor with that tag. */
window.PGC = {
  norm: s => String(s).replace(/<[^>]*>/g, '').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&nbsp;|\u00a0/g, ' ').replace(/&#39;|’/g, "'").replace(/\s+/g, ''),
  text: n => PGC.norm((n.props && typeof n.props.text === 'string' ? n.props.text : '')) + (n.children || []).map(PGC.text).join(''),
  id: n => { const p = n.props || {}; return p.id || ((p._attrs || []).find(a => a.name === 'id') || {}).value; },
  find(root, want) {
    const hits = [];
    (function walk(n, path) {
      if (PGC.text(n) !== want) { (n.children || []).forEach(c => walk(c, path.concat(n))); return; }
      const kid = (n.children || []).find(c => PGC.text(c) === want);
      if (kid) { walk(kid, path.concat(n)); return; }
      hits.push({ n, path });
    })(root, []);
    if (hits.length) return hits;
    (function walk(n, path) { const t = PGC.text(n); if (t.indexOf(want) < 0) return; if (t === want) { hits.push({ n, path }); return; } (n.children || []).forEach(c => walk(c, path.concat(n))); })(root, []);
    return hits;
  },
  run(tree, edits) {
    const log = []; let ok = 0;
    for (const [sec, old, neu, tag] of edits) {
      let root = tree;
      if (sec) { root = null; (function w(n) { if (root) return; if (PGC.id(n) === sec) { root = n; return; } (n.children || []).forEach(w); })(tree); }
      if (!root) { log.push('NO SECTION ' + sec); continue; }
      const hits = PGC.find(root, PGC.norm(old));
      if (hits.length !== 1) { log.push(hits.length + ' hits: ' + sec + ' | ' + old.slice(0, 60)); continue; }
      const { n, path } = hits[0];
      if (neu === null) {
        const line = path.concat(n); let i = line.length - 1;
        while (i > 0 && !(line[i].props && (line[i].props.tag === tag))) i--;
        if (i < 1) { log.push('no <' + tag + '> for ' + old.slice(0, 50) + ' :: ' + line.map(x => x.type + ':' + ((x.props || {}).tag || (x.props || {}).contentType || '')).slice(-4).join('>')); continue; }
        const par = line[i - 1]; par.children.splice(par.children.indexOf(line[i]), 1); ok++; continue;
      }
      const kids = n.children || [];
      const kinds = kids.map(k => ((k.props || {}).tag || (k.props || {}).contentType || k.type) + ':' + String((k.props || {}).text || '').slice(0, 24));
      if (!kids.length) {
        if (n.type === 'semantic' && /<|&/.test(neu)) { n.props.text = ''; n.children = [{ type: 'content', props: { contentType: 'span', text: neu, cssClass: '' }, children: [] }]; }
        else n.props.text = neu;
      } else { log.push('merged ' + sec + ' | ' + old.slice(0, 40) + ' <- ' + kinds.join(' / ')); if (n.props) n.props.text = ''; n.children = [{ type: 'content', props: { contentType: 'span', text: neu, cssClass: '' }, children: [] }]; }
      ok++;
    }
    return { ok, of: edits.length, log };
  }
};
