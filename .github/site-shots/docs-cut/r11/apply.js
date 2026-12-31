// Applies out/<slug>.json operations to the open page's tree. Needs __pgd, __pgd2, __pgd4.
window.APPLY = async function (job, opts) {
  opts = opts || {}; const b = StyleDesigner.aiBridge(); const tree = JSON.parse(b.treeJSON()); const log = [];
  localStorage['__bak_' + job.slug] = ''; try { window.__bak = window.__bak || {}; window.__bak[job.slug] = b.treeJSON(); } catch (e) {}
  const frag = async h => { const n = await PGD.frag(h); PGD.mergeAll({ type: 'root', props: {}, children: n }); return n; };
  const isH = (n, t) => (n.type === 'semantic' || n.type === 'content') && (n.props.tag === t || n.props.contentType === t);
  const hLevel = n => { const p = n.props || {}; const t = p.tag || p.level || p.contentType || ''; const m = String(t).match(/^h([1-6])$/) || String(p.level || '').match(/^h?([1-6])$/); return m ? +m[1] : (p.contentType === 'heading' ? +(String(p.level || p.headingLevel || p.tag || '2').replace('h', '')) : 0); };
  const partRange = id => { const r = PGD.byId(tree, id); if (!r) return null; const k = r.parent.children; const i = k.indexOf(r.node); const lv = hLevel(r.node) || 3; let j = i + 1; while (j < k.length && !(hLevel(k[j]) && hLevel(k[j]) <= lv)) j++; return { p: r.parent, i, j, lv }; };
  const toc = PGD.findParent(tree, n => n.type === 'semantic' && n.props.tag === 'nav' && /docs-toc/.test(n.props.cssClass || '') && /mb-10/.test(n.props.cssClass || ''), null);
  const tocLi = href => toc && PGD.linkLi(toc.node, href);
  const addToc = async (afterHref, id, title, before) => { if (tocLi('#' + id)) return; const n = await PGD.frag('<li><a href="#' + id + '">' + title + '</a></li>'); const l = tocLi(afterHref); if (!l) { log.push('NO TOC ' + afterHref); return; } const j = l.parent.children.indexOf(l.node); l.parent.children.splice(before ? j : j + 1, 0, ...n); };
  const allText = fn => { (function w(n) { const p = n.props || {}; ['text', 'html'].forEach(k => { if (typeof p[k] === 'string') { const r = fn(p[k]); if (r !== p[k]) p[k] = r; } }); (p._attrs || []).forEach(a => { if (['aria-label', 'data-cell', 'title', 'alt'].includes(a.name) && typeof a.value === 'string') { const r = fn(a.value); if (r !== a.value) a.value = r; } }); (n.children || []).forEach(w); })(tree); };
  for (const o of job.ops) {
    const a = (o.arg || [])[0];
    if (o.op === 'text') { let c = 0; allText(t => { if (t.includes(o.old)) { c += t.split(o.old).length - 1; return t.split(o.old).join(o.new); } return t; }); log.push((c ? '' : 'MISS ') + 'text ' + o.old.slice(0, 40) + ' x' + c); continue; }
    if (o.op === 'section-replace') { const r = PGD.byId(tree, a); if (!r) { log.push('MISS sec ' + a); continue; } const n = await frag(o.html); r.parent.children.splice(r.parent.children.indexOf(r.node), 1, ...n); const l = tocLi('#' + a); if (l) { const nn = await PGD.frag('<li><a href="#' + o.id + '">' + o.title + '</a></li>'); l.parent.children.splice(l.parent.children.indexOf(l.node), 1, ...nn); } log.push('sec= ' + o.id); continue; }
    if (o.op === 'section-after' || o.op === 'section-before') { const r = PGD.byId(tree, a); if (!r) { log.push('MISS sec ' + a); continue; } if (PGD.byId(tree, o.id)) { log.push('HAS ' + o.id); continue; } const n = await frag(o.html); r.parent.children.splice(r.parent.children.indexOf(r.node) + (o.op === 'section-after' ? 1 : 0), 0, ...n); await addToc('#' + a, o.id, o.title, o.op === 'section-before'); log.push('sec+ ' + o.id); continue; }
    if (o.op === 'section-append') { const r = PGD.byId(tree, a); if (!r) { log.push('MISS sec ' + a); continue; } if (o.ids.some(i => PGD.byId(tree, i))) { log.push('HAS ' + o.ids); continue; } r.node.children.push(...await frag(o.html)); log.push('app ' + a + ' ' + o.ids); continue; }
    if (o.op === 'part-replace') { const g = partRange(a); if (!g) { log.push('MISS part ' + a); continue; } g.p.children.splice(g.i, g.j - g.i, ...await frag(o.html)); log.push('part= ' + a + ' (' + (g.j - g.i) + ')'); continue; }
    if (o.op === 'part-after') { const g = partRange(a); if (!g) { log.push('MISS part ' + a); continue; } if (o.ids.some(i => PGD.byId(tree, i))) { log.push('HAS ' + o.ids); continue; } g.p.children.splice(g.j, 0, ...await frag(o.html)); log.push('part+ ' + o.ids); continue; }
    if (o.op === 'part-append') { const g = partRange(a); if (!g) { log.push('MISS part ' + a); continue; } g.p.children.splice(g.j, 0, ...await frag(o.html)); log.push('part.. ' + a); continue; }
    if (o.op === 'section-intro') { const r = PGD.byId(tree, a); if (!r) { log.push('MISS sec ' + a); continue; } const k = r.node.children; let i = k.findIndex(n => hLevel(n) === 2) + 1, j = i; while (j < k.length && !hLevel(k[j])) j++; k.splice(i, j - i, ...await frag(o.html)); log.push('intro ' + a); continue; }
    if (o.op === 'section-lead') { const r = PGD.byId(tree, a); if (!r) { log.push('MISS sec ' + a); continue; } const k = r.node.children; let i = k.findIndex(n => hLevel(n) === 2) + 1; while (i < k.length && /(d-flex flex-wrap.*fg-3|^alert )/.test((k[i].props || {}).cssClass || '')) i++; k.splice(i, 0, ...await frag(o.html)); log.push('lead ' + a + ' @' + i); continue; }
    if (o.op === 'drop-part') { const g = partRange(a); if (!g) { log.push('MISS part ' + a); continue; } g.p.children.splice(g.i, g.j - g.i); log.push('part- ' + a); continue; }
    if (o.op === 'drop-section') { const r = PGD.byId(tree, a); if (r) { r.parent.children.splice(r.parent.children.indexOf(r.node), 1); const l = tocLi('#' + a); if (l) l.parent.children.splice(l.parent.children.indexOf(l.node), 1); } log.push('sec- ' + a); continue; }
    if (o.op === 'h1' || o.op === 'lead') { const art = PGD.byId(tree, 'docs-' + job.slug); const f = PGD.findParent(art.node, n => o.op === 'h1' ? /text-4xl/.test(n.props.cssClass || '') : /fw-light fg-2/.test(n.props.cssClass || ''), null); f.node.props.text = o.text; f.node.children = []; log.push(o.op); continue; }
    if (o.op === 'drop-row') { const tx = n => { const p = n.props || {}; return [p.text, p.html].filter(x => typeof x === 'string').join(' ').replace(/<[^>]+>/g, '').concat(' ', (n.children || []).map(tx).join(' ')).replace(/\s+/g, ' ').trim(); }; let c = 0; (function w(n) { n.children = (n.children || []).filter(k => { if ((k.props || {}).tag === 'tr' && tx(k).includes(o.text)) { c++; return false; } w(k); return true; }); })(tree); log.push((c ? '' : 'MISS ') + 'drop-row ' + c); continue; }
    if (o.op === 'rx') { const L = o.list.map(x => [new RegExp(x[0], 'g'), x[1]]); let c = 0; allText(t => { let u = t; L.forEach(([r, to]) => { u = u.replace(r, to); }); if (u !== t) c++; return u; }); log.push('rx ' + c); continue; }
    if (o.op === 'drop-notes') { const RN = /^Available from 2026\.11\.0\.( That version is not released yet\.| The current release has the (menu|notification list) described above\.)?$/; const txt = n => { const p = n.props || {}; return [p.text, p.html].filter(x => typeof x === 'string').join(' ').replace(/<[^>]+>/g, '').concat(' ', (n.children || []).map(txt).join(' ')).replace(/\s+/g, ' ').trim(); }; let c = 0; (function w(n) { if (!n.children) return; n.children = n.children.filter(k => { if (RN.test(txt(k))) { c++; return false; } w(k); return true; }); })(tree); log.push('notes ' + c); continue; }
    if (o.op === 'keep') { window.__keep = {}; for (const i of o.ids) { const g = partRange(i); if (!g) { log.push('MISS keep ' + i); continue; } window.__keep[i] = JSON.stringify(g.p.children.slice(g.i, g.j)); } log.push('keep ' + Object.keys(window.__keep).length); continue; }
    if (o.op === 'restore') { for (const i of o.ids) { const g = partRange(i); if (!g || !window.__keep[i] || !/%%KEEP/.test(JSON.stringify(g.p.children.slice(g.i, g.j)))) { log.push('MISS restore ' + i); continue; } g.p.children.splice(g.i, g.j - g.i, ...JSON.parse(window.__keep[i])); } log.push('restore ' + o.ids.length); continue; }
    log.push('?? ' + o.op);
  }
  if (!opts.dry) b.apply(tree);
  return log;
};

window.NEWPAGE = async function (job, opts) {
  opts = opts || {}; const b = StyleDesigner.aiBridge(); const tree = JSON.parse(b.treeJSON());
  const idOf = n => (n.props || {}).id || (((n.props || {})._attrs || []).find(a => a.name === 'id') || {}).value || '';
  const f = PGD.findParent(tree, n => /^docs-/.test(idOf(n)) && /docs-content/.test((n.props || {}).cssClass || ''), null);
  if (!f) return 'NO ARTICLE'; const was = idOf(f.node);
  const n = await PGD.frag(job.html); PGD.mergeAll({ type: 'root', props: {}, children: n });
  f.parent.children.splice(f.parent.children.indexOf(f.node), 1, ...n);
  if (!opts.dry) b.apply(tree); return was + ' => ' + idOf(n[0]) + ' (' + n.length + ')';
};
