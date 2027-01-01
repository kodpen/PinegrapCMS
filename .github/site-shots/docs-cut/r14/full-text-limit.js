// llms-full.txt passed 2 MB, above which the file window gives no text. GET then reads
// the served file and works out its digest; SHORTL writes its links without the host.
window.GET = async id => {
  const f = (await FX({ type: 'explorer_file_get', id })).file;
  if (f && f.content === null && f.content_too_large) {
    const b = await fetch('/' + f.name + '?x=' + Date.now(), { credentials: 'omit', cache: 'no-store' }).then(r => r.arrayBuffer());
    if (b.byteLength !== f.size) throw new Error('size ' + f.name);
    f.content = new TextDecoder('utf-8', { ignoreBOM: true }).decode(b);
    f.content_digest = [...new Uint8Array(await crypto.subtle.digest('SHA-1', b))].map(x => x.toString(16).padStart(2, '0')).join('');
  }
  return f;
};
window.SHORTL = t => t.replace(/\]\(https:\/\/pinegrap\.com\//g, '](/');
// In REFRESH: f.slice(0, a) + SHORTL(M[s]) + f.slice(e)
