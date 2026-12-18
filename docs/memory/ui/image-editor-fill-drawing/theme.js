// The board's theme, from its address: ?theme=light, else dark.
document.addEventListener('DOMContentLoaded', function () {
    var light = /theme=light/.test(location.search);

    document.documentElement.setAttribute('data-theme', light ? 'light' : 'dark');
    Array.prototype.forEach.call(document.querySelectorAll('.pgie'), function (node) { node.classList.toggle('pgie-dark', !light); });
});
