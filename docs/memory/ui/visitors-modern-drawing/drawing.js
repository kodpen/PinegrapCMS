/* Fills every element carrying data-spark="3,5,8" with a small trend line of those values. */
function pgSheetSparks() {
  Array.prototype.forEach.call(document.querySelectorAll('[data-spark]'), function (el) {
    var a = el.getAttribute('data-spark').split(',').map(Number), max = Math.max.apply(null, a), n = a.length;
    var d = a.map(function (v, i) { return (i ? 'L' : 'M') + (2 + 92 * i / (n - 1)).toFixed(1) + ' ' + (21 - 18 * v / max).toFixed(1); }).join(' ');
    el.innerHTML = '<svg class="spark" viewBox="0 0 96 24"><path d="' + d + '"/></svg>';
  });
}

/* Draws a sheet's line chart as the report-page sheet does: this period solid over a light area, the earlier period dashed. */
function pgSheetPlot(id, o) {
  var W = o.width, H = o.height, L = 46, R = 10, T = 10, B = 26, n = o.cur.length;
  function x(i) { return L + (W - L - R) * i / (n - 1); }
  function y(v) { return T + (H - T - B) * (1 - v / o.max); }
  function path(a) { return a.map(function (v, i) { return (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1); }).join(' '); }
  var s = '<svg viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none">';
  o.ticks.forEach(function (v) {
    s += '<line class="grid" x1="' + L + '" x2="' + (W - R) + '" y1="' + y(v) + '" y2="' + y(v) + '"/>';
    s += '<text x="' + (L - 10) + '" y="' + (y(v) + 4) + '" text-anchor="end">' + v.toLocaleString('tr-TR') + '</text>';
  });
  o.at.forEach(function (i, k) {
    s += '<text x="' + x(i) + '" y="' + (H - 6) + '" text-anchor="' + (k === 0 ? 'start' : k === o.at.length - 1 ? 'end' : 'middle') + '">' + o.days[k] + '</text>';
  });
  s += '<path class="area" d="' + path(o.cur) + ' L' + x(n - 1) + ' ' + y(0) + ' L' + x(0) + ' ' + y(0) + ' Z"/>';
  s += '<path class="prv" d="' + path(o.prv) + '"/><path class="cur" d="' + path(o.cur) + '"/></svg>';
  document.getElementById(id).innerHTML = s;
}
