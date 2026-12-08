import sonnerCss from './sonner-inline.css?raw';
import './madini.css';
import { connect } from './connect';
import { isSignedIn } from './api';

const ROUTES: Record<string, () => Promise<{ default: string }>> = {
  '/': () => import('./pages/landing.html?raw'),
  '/library': () => import('./pages/library.html?raw'),
  '/explore': () => import('./pages/capture.html?raw'),
  '/capture': () => import('./pages/capture.html?raw'),
  '/feed': () => import('./pages/feed.html?raw'),
  '/shelves': () => import('./pages/shelves.html?raw'),
  '/communities': () => import('./pages/communities.html?raw'),
  '/auth/sign-in': () => import('./pages/auth-sign-in.html?raw'),
  '/auth/callback': () => import('./pages/auth-callback.html?raw'),
  '/library/:id': () => import('./pages/library-item.html?raw'),
  '/people/:handle': () => import('./pages/people.html?raw'),
  '/shelves/:id': () => import('./pages/shelf-detail.html?raw'),
  '/communities/:id': () => import('./pages/community-detail.html?raw'),
};

const TITLES: Record<string, string> = {
  '/': 'Madini | Keep what you learn from',
  '/library': 'Library | Madini',
  '/capture': 'Capture | Madini',
  '/explore': 'Explore | Madini',
  '/feed': 'Feed | Madini',
  '/shelves': 'Shelves | Madini',
  '/communities': 'Communities | Madini',
  '/auth/sign-in': 'Sign in | Madini',
  '/auth/callback': 'Signing in · Madini',
  '/library/:id': 'Library item | Madini',
  '/people/:handle': 'Person | Madini',
  '/shelves/:id': 'Shelf | Madini',
  '/communities/:id': 'Community | Madini',
};

const GENERIC_DESCRIPTION = 'A personal library for anything worth learning from. Save, organise and share with credit.';
const DESCRIPTIONS: Record<string, string> = {
  '/': GENERIC_DESCRIPTION,
  '/library': 'Everything you kept, searchable down to the words inside.',
  '/capture': 'Paste a link. Madini keeps the actual material with its credit.',
  '/explore': 'Find shared resources and learning communities.',
  '/feed': 'What people are learning from, shared with credit. Newest first.',
  '/shelves': 'Ordered paths through your library, with progress and private notes.',
  '/communities': 'Curated rooms for shared learning material, organised by category.',
  '/library/:id': 'Everything you kept, searchable down to the words inside.',
  '/people/:handle': 'What people are learning from, shared with credit. Newest first.',
  '/shelves/:id': 'An ordered path through your library, with progress and private notes.',
  '/communities/:id': 'Small rooms for shared material, with credit intact.',
};

const OG_IMAGE = 'https://hercules-cdn.com/file_24rgbZgzBmykMrD1g5aAu7o4';
const FAVICON = 'https://hercules-cdn.com/file_1drK7z9DBfEgHWCZSc5mcG37';
const HERO_PRELOAD = 'https://hercules-cdn.com/cdn-cgi/image/w=1600,quality=85,fit=scale-down,format=auto/file_anVclB3kFfaMEEZVq4bXw8BI';

type MetaAttr = 'name' | 'property';

function setMeta(attr: MetaAttr, key: string, content: string): void {
  let el = document.head.querySelector<HTMLMetaElement>(`meta[${attr}="${key}"]`);
  if (!el) {
    el = document.createElement('meta');
    el.setAttribute(attr, key);
    document.head.appendChild(el);
  }
  el.setAttribute('content', content);
}

function removeMeta(attr: MetaAttr, key: string): void {
  document.head.querySelector(`meta[${attr}="${key}"]`)?.remove();
}

function setLink(rel: string, attrs: Record<string, string>): void {
  let el = document.head.querySelector<HTMLLinkElement>(`link[rel="${rel}"]`);
  if (!el) {
    el = document.createElement('link');
    el.setAttribute('rel', rel);
    document.head.appendChild(el);
  }
  for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, v);
}

function removeLink(rel: string): void {
  document.head.querySelector(`link[rel="${rel}"]`)?.remove();
}

// Vite keeps this id in dev but drops it from the production build's rewritten
// CSS link, so fall back to the non-font stylesheet.
const appCss: HTMLLinkElement | null =
  (document.getElementById('app-css') as HTMLLinkElement | null) ??
  Array.from(document.querySelectorAll<HTMLLinkElement>('link[rel="stylesheet"]'))
    .find((l) => !l.getAttribute('href')?.includes('fonts.css')) ??
  null;
const ORIGINAL_CSS = appCss ? appCss.href : '';
let sonnerEl: HTMLStyleElement | null = null;

// ---- Theme ----
// Light is the default, but the toggle in each page must actually work.
function currentTheme(): 'light' | 'dark' {
  return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

function applyTheme(theme: 'light' | 'dark'): void {
  const root = document.documentElement;
  root.classList.remove('light', 'dark');
  root.classList.add(theme);
  root.style.colorScheme = theme;
  try { localStorage.setItem('theme', theme); } catch { /* storage unavailable */ }
}

// Delegated so it keeps working after render() replaces the page markup.
document.addEventListener('click', (event) => {
  const target = event.target as Element | null;
  const button = target?.closest?.('button[aria-label="Toggle theme"]');
  if (!button) return;
  applyTheme(currentTheme() === 'dark' ? 'light' : 'dark');
});

// Resolve dynamic routes against the exact-match ROUTES map.
function resolveRoute(path: string): string | null {
  if (Object.prototype.hasOwnProperty.call(ROUTES, path)) return path;
  if (/^\/library\/[^/]+$/.test(path)) return '/library/:id';
  if (/^\/people\/[^/]+$/.test(path)) return '/people/:handle';
  if (/^\/shelves\/[^/]+$/.test(path)) return '/shelves/:id';
  if (/^\/communities\/[^/]+$/.test(path)) return '/communities/:id';
  return null;
}

function simplifyNavigation(path: string): void {
  const destination = path.startsWith('/library') || path === '/capture' ? '/library'
    : path.startsWith('/shelves') ? '/shelves' : '/explore';
  for (const nav of document.querySelectorAll('nav')) {
    const feed = nav.querySelector<HTMLAnchorElement>('a[href="/feed"]');
    if (!feed || !nav.querySelector('a[href="/communities"]')) continue;
    nav.querySelector('a[href="/capture"]')?.remove();
    nav.querySelector('a[href="/communities"]')?.remove();
    feed.href = '/explore';
    const label = Array.from(feed.childNodes).find((node) => node.nodeType === Node.TEXT_NODE && node.textContent?.trim());
    if (label) label.textContent = 'Explore';
    feed.removeAttribute('aria-label');
    nav.append(feed);
    nav.classList.add('madini-destinations');
    for (const link of nav.querySelectorAll('a')) {
      link.removeAttribute('aria-current');
      link.removeAttribute('data-status');
      link.classList.remove('!text-primary', 'bg-accent', 'bg-primary/10', 'bg-primary/12', 'text-primary', 'text-accent-foreground');
      if (link.getAttribute('href') === destination) link.setAttribute('aria-current', 'page');
    }
  }
}

let renderVersion = 0;

async function render(): Promise<void> {
  const version = ++renderVersion;
  const path = window.location.pathname.replace(/^\/learn\/(\d+)$/, '/shelves/$1');
  if (path === '/' && isSignedIn()) {
    location.replace('/library');
    return;
  }
  const routeKey = resolveRoute(path);
  const isKnown = routeKey !== null;
  const isAuth = path === '/auth/sign-in';
  const isNotFound = !isKnown;
  const key = routeKey ?? path;

  // ---- Body (no wrapper elements: injected straight into <body>) ----
  const { default: html } = routeKey ? await ROUTES[routeKey]() : await import('./pages/404.html?raw');
  if (version !== renderVersion) return;
  document.body.innerHTML = html;
  document.body.dataset.route = key;
  document.querySelectorAll('nav').forEach((navigation, index) => {
    if (!navigation.hasAttribute('aria-label')) navigation.setAttribute('aria-label', index ? 'Mobile navigation' : 'Main navigation');
  });
  if (isKnown && path !== '/' && !path.startsWith('/auth/')) simplifyNavigation(path);
  if (isNotFound) {
    document.body.querySelectorAll('code').forEach((element) => {
      if (element.textContent === '/zzz-not-a-route') element.textContent = path;
    });
  }

  // ---- Title ----
  document.title = isKnown ? (TITLES[key] ?? 'Madini') : 'Madini';

  // ---- Root element attributes ----
  const root = document.documentElement;
  if (isAuth) {
    root.setAttribute('lang', 'en-US');
    root.setAttribute('dir', 'ltr');
    // The auth app is always light; keep the user's saved preference untouched.
    root.classList.remove('light', 'dark');
    root.classList.add('light');
    root.removeAttribute('style');
  } else {
    root.setAttribute('lang', 'en');
    root.removeAttribute('dir');
    let saved: 'light' | 'dark' = currentTheme();
    try {
      const v = localStorage.getItem('theme');
      if (v === 'light' || v === 'dark') saved = v;
    } catch { /* storage unavailable */ }
    root.classList.remove('light', 'dark');
    root.classList.add(saved);
    root.style.colorScheme = saved;
  }

  // ---- Stylesheet (auth app has its own CSS) ----
  if (appCss) appCss.href = isAuth ? '/auth.css' : (ORIGINAL_CSS || '/hercules.css');

  // ---- Viewport ----
  const viewport = document.querySelector<HTMLMetaElement>('meta[name="viewport"]');
  if (viewport) {
    viewport.setAttribute('content', isAuth
      ? 'width=device-width, initial-scale=1.0, viewport-fit=cover'
      : 'width=device-width, initial-scale=1.0');
  }

  // ---- Description ----
  if (isAuth) {
    removeMeta('name', 'description');
  } else {
    setMeta('name', 'description', isNotFound ? GENERIC_DESCRIPTION : (DESCRIPTIONS[key] ?? GENERIC_DESCRIPTION));
  }

  // ---- OG / Twitter (not present on the auth app) ----
  const socialMeta: Array<[MetaAttr, string, string]> = [
    ['property', 'og:site_name', 'Madini'],
    ['property', 'og:type', 'website'],
    ['property', 'og:title', path === '/' ? 'Madini | Keep what you learn from' : 'Madini'],
    ['property', 'og:description', GENERIC_DESCRIPTION],
    ['property', 'og:image', OG_IMAGE],
    ['name', 'twitter:card', 'summary_large_image'],
    ['name', 'twitter:image', OG_IMAGE],
  ];
  for (const [attr, key, content] of socialMeta) {
    if (isAuth) removeMeta(attr, key);
    else setMeta(attr, key, content);
  }

  // ---- Favicon ----
  removeLink('apple-touch-icon');
  if (isAuth) {
    setLink('icon', { href: 'data:,' });
  } else {
    setLink('icon', { type: 'image/png', href: FAVICON });
    setLink('apple-touch-icon', { href: FAVICON });
  }

  // ---- Hero image preload (landing only) ----
  const preload = document.head.querySelector<HTMLLinkElement>('link[rel="preload"][as="image"]');
  if (path === '/') {
    setLink('preload', { as: 'image', href: HERO_PRELOAD });
  } else if (preload) {
    preload.remove();
  }

  // ---- Runtime-injected toaster stylesheet (not present on the auth app) ----
  if (!isAuth) {
    if (!sonnerEl) {
      sonnerEl = document.createElement('style');
      sonnerEl.setAttribute('type', 'text/css');
      document.head.appendChild(sonnerEl);
    }
    sonnerEl.textContent = sonnerCss;
  } else if (sonnerEl) {
    sonnerEl.remove();
    sonnerEl = null;
  }

  // ---- robots (404 only) ----
  if (isNotFound) setMeta('name', 'robots', 'noindex');
  else removeMeta('name', 'robots');

  // ---- Bind the page to the Laravel API ----
  connect(path);
}

function renderPage(): void {
  void render().catch(() => { document.body.textContent = 'Madini couldn’t load this page. Reload to try again.'; });
}

renderPage();
window.addEventListener('popstate', renderPage);
