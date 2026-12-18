// The board's theme, from its address: ?theme=light, else dark.
document.documentElement.setAttribute('data-bs-theme', /theme=light/.test(location.search) ? 'light' : 'dark');
