// Binds the static Madini pages to the Laravel API.
// The design markup is left untouched; lists are refreshed by cloning the
// existing card templates so live data inherits the exact same styling.
import {
  api, ApiError, getSessionUser, setSession, clearSession, isSignedIn,
  type SaveRecord, type Post, type Author,
  type LearningPath, type Community, type Publication,
} from './api';

const KIND_LABEL: Record<string, string> = {
  video: 'Video', audio: 'Audio', article: 'Article', pdf: 'PDF', document: 'Document',
  image: 'Images', post: 'Post', link: 'Link',
};
const STATUS_LABEL: Record<string, string> = {
  ready: 'Ready', link_only: 'Link only', failed: 'Failed',
  queued: 'Queued', fetching: 'Fetching…', quota: 'Quota reached',
};
const PAGE_SIZE = 8;

// The sample library cards link to i1…i7. Those are demo ids, not backend ids,
// so the detail page renders them locally instead of calling the API.
const SAMPLE_ITEMS: Record<string, {
  title: string; creator: string; platform: string; kind: string; status: string;
  location: string; meta: string; url: string; note?: string; excerpt?: string; tags: string[];
}> = {
  i1: { title: 'Photosynthesis, start to finish: the light and dark reactions', creator: 'Dr. Wanjiru Kamau', platform: 'YouTube', kind: 'Video', status: 'Ready', location: 'On this device', meta: '20 Nov 2026 · 41:00 · 612 MB', url: 'https://www.youtube.com/watch?v=photosynthesis', excerpt: 'A full walk through the light-dependent reactions and the Calvin cycle, with a note on where rubisco fits.', tags: ['biology', 'photosynthesis'] },
  i2: { title: 'Jifunze Kiswahili, episode 12: at the market', creator: 'Mama Zawadi', platform: 'Apple Podcasts', kind: 'Audio', status: 'Ready', location: 'In your library', meta: '18 Nov 2026 · 29:00 · 21 MB', url: 'https://podcasts.apple.com/jifunze-kiswahili/12', excerpt: 'Greetings, bargaining and the phrases you actually need at the market.', tags: ['languages', 'swahili'] },
  i3: { title: 'Engineering faster Rubisco: a review of carbon fixation efficiency', creator: 'Okafor, Lindqvist and Mutua', platform: 'arXiv', kind: 'PDF / doc', status: 'Ready', location: 'In your library', meta: '15 Nov 2026 · 28 pages · 3.4 MB', url: 'https://arxiv.org/abs/rubisco-review', excerpt: 'Rubisco is slow and easily confused by oxygen. This review compares engineering approaches to carbon fixation.', tags: ['biology', 'engineering'] },
  i4: { title: 'On slow productivity', creator: 'Cal Newport', platform: 'Substack', kind: 'Article', status: 'Ready', location: 'In your library', meta: '12 Nov 2026 · 614 KB', url: 'https://calnewport.substack.com/slow-productivity', note: 'Original removed. Your copy is safe.', excerpt: 'Doing fewer things, at a natural pace, with a bias toward quality.', tags: ['focus'] },
  i5: { title: 'Spice routes of Zanzibar: a visual guide', creator: '@zanzibar.kitchen', platform: 'Instagram', kind: 'Images', status: 'Ready', location: 'In your library', meta: '8 Nov 2026 · 18 MB', url: 'https://instagram.com/p/spice-routes', tags: ['food', 'history'] },
  i6: { title: 'Astronomy for everyone: reading the night sky', creator: 'Sky Notes Podcast', platform: 'Spotify', kind: 'Audio', status: 'Link only', location: 'Not stored', meta: '6 Nov 2026 · 47:00', url: 'https://open.spotify.com/episode/night-sky', note: 'Spotify streams are DRM-protected, so only the details were kept.', tags: ['astronomy'] },
  i7: { title: 'Saved from example.com', creator: 'Unknown', platform: 'Example', kind: 'Article', status: 'Failed', location: 'Not stored', meta: '2 Nov 2026', url: 'https://example.com', note: 'The source could not be reached. Check the link and try again.', tags: [] },
};

function esc(v: unknown): string {
  return String(v ?? '').replace(/[&<>"']/g, (c) =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c] as string));
}

function webUrl(value: string | null | undefined): string | null {
  if (!value) return null;
  try {
    const url = new URL(value, location.origin);
    return url.protocol === 'https:' || url.protocol === 'http:' ? url.href : null;
  } catch { return null; }
}

function fmtDate(v: string | null): string {
  if (!v) return '';
  const d = new Date(v);
  return Number.isNaN(d.getTime()) ? String(v) : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}
function fmtBytes(n: number | null): string {
  if (!n) return '0 B';
  if (n >= 1024 ** 3) return `${(n / 1024 ** 3).toFixed(1)} GB`;
  if (n >= 1024 ** 2) return `${Math.round(n / 1024 ** 2)} MB`;
  if (n >= 1024) return `${Math.round(n / 1024)} KB`;
  return `${n} B`;
}
function fmtDuration(s: number | null): string {
  if (!s) return '';
  const m = Math.floor(s / 60), r = s % 60;
  return `${m}:${String(r).padStart(2, '0')}`;
}
function saveLocation(item: SaveRecord): string {
  if (item.mediaState === 'delivered') return 'File delivered previously';
  if (item.mediaState === 'staged' || item.mediaState === 'cloud') return 'File available';
  if (item.bodyText) return 'Saved text available';
  if (item.transcript) return 'Transcript available';
  return 'No file available';
}
// Keeps the leading SVG icon while replacing the label text of a badge.
function setLabel(el: Element | null, text: string): void {
  if (!el) return;
  const svg = el.querySelector('svg');
  const kids: Node[] = svg ? [svg.cloneNode(true), document.createTextNode(text)] : [document.createTextNode(text)];
  el.replaceChildren(...kids);
}

function toast(message: string, kind: 'ok' | 'err' = 'ok'): void {
  document.getElementById('madini-toast')?.remove();
  const el = document.createElement('div');
  el.id = 'madini-toast';
  el.setAttribute('role', 'status');
  el.className = `fixed bottom-5 left-1/2 z-[70] -translate-x-1/2 rounded-lg border px-4 py-2 text-sm shadow-lg ${kind === 'ok' ? 'bg-card text-foreground' : 'bg-destructive text-destructive-foreground'}`;
  el.textContent = message;
  document.body.appendChild(el);
  window.setTimeout(() => el.remove(), 4200);
}

async function safe<T>(fn: () => Promise<T>): Promise<T | null> {
  try { return await fn(); }
  catch (e) {
    const msg = e instanceof ApiError ? e.message : 'Something went wrong.';
    if (!(e instanceof ApiError && e.status === 401)) toast(msg, 'err');
    return null;
  }
}

function mark(state: 'live' | 'demo' | 'error' | 'loading'): void {
  document.body.dataset.api = state;
  const old = document.getElementById('madini-loading');
  old?.remove();
  if (state === 'loading') {
    const el = document.createElement('div');
    el.id = 'madini-loading';
    el.className = 'fixed top-3 right-3 z-[65] inline-flex items-center gap-2 rounded-full border bg-card/90 px-3 py-1.5 text-xs text-muted-foreground shadow-sm backdrop-blur';
    el.innerHTML = '<span class="size-2 animate-pulse rounded-full bg-primary"></span> Loading live data…';
    document.body.appendChild(el);
  }
}

function cloneCard(container: Element, template: Element, build: (c: HTMLElement) => void): HTMLElement {
  const c = template.cloneNode(true) as HTMLElement;
  build(c);
  return c;
}
function findByText(sel: string, text: string): HTMLElement | null {
  return Array.from(document.querySelectorAll<HTMLElement>(sel)).find((e) => e.textContent?.trim() === text) ?? null;
}
function setText(sel: string, text: string): void {
  const el = document.querySelector<HTMLElement>(sel);
  if (el) el.textContent = text;
}

// Several controls are rendered disabled in the static markup. Re-enable the
// ones we actually wire to the API.
function enable(btn: HTMLElement | null | undefined): void {
  if (!btn) return;
  btn.removeAttribute('disabled');
  btn.removeAttribute('data-disabled');
  (btn as HTMLButtonElement).disabled = false;
}

// ---------------------------------------------------------------- Modal
interface ModalOptions {
  title: string;
  body: string;
  confirmLabel?: string;
  danger?: boolean;
  onConfirm?: (root: HTMLElement) => Promise<boolean | void> | boolean | void;
  extra?: (root: HTMLElement, close: () => void) => void;
}

function modal(opts: ModalOptions): () => void {
  document.querySelector<HTMLDialogElement>('#madini-modal')?.close();
  const trigger = document.activeElement;
  const overlay = document.createElement('dialog');
  overlay.setAttribute('aria-labelledby', 'madini-modal-title');
  overlay.id = 'madini-modal';
  overlay.className = 'madini-dialog';
  overlay.innerHTML = `
    <div class="w-full max-w-md rounded-2xl border bg-card p-6 shadow-2xl">
      <div class="flex items-start justify-between gap-3 pb-4">
        <h2 id="madini-modal-title" class="font-serif text-xl font-semibold tracking-tight">${esc(opts.title)}</h2>
        <button type="button" data-close class="rounded-md p-1 text-muted-foreground hover:bg-muted hover:text-foreground" aria-label="Close">
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="M18 6 6 18"></path><path d="m6 6 12 12"></path></svg>
        </button>
      </div>
      <div data-body>${opts.body}</div>
      <p data-error role="alert" class="hidden pt-2 text-xs text-destructive"></p>
      ${opts.confirmLabel ? `<div class="flex justify-end gap-2 pt-5"><button type="button" data-close class="h-9 rounded-md border border-input px-3 text-sm font-medium hover:bg-muted">Cancel</button><button type="button" data-confirm class="h-9 rounded-md px-3 text-sm font-medium ${opts.danger ? 'bg-destructive text-destructive-foreground' : 'bg-primary text-primary-foreground'}">${esc(opts.confirmLabel)}</button></div>` : ''}
    </div>`;
  document.body.appendChild(overlay);
  const close = () => overlay.close();
  overlay.addEventListener('close', () => {
    overlay.remove();
    if (!document.querySelector('dialog[open]') && trigger instanceof HTMLElement && trigger.isConnected) trigger.focus();
  });
  overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
  overlay.querySelectorAll<HTMLElement>('[data-close]').forEach((b) => b.addEventListener('click', close));

  const err = overlay.querySelector<HTMLElement>('[data-error]')!;
  const body = overlay.querySelector<HTMLElement>('[data-body]')!;
  opts.extra?.(body, close);
  body.querySelectorAll('label').forEach((label, index) => {
    const field = label.nextElementSibling;
    if (label.htmlFor || !(field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement || field instanceof HTMLSelectElement)) return;
    field.id ||= `madini-modal-field-${index}`;
    label.htmlFor = field.id;
  });
  overlay.showModal();
  const initial = opts.danger ? overlay.querySelectorAll<HTMLElement>('[data-close]')[1] : body.querySelector<HTMLElement>('input, textarea, select');
  initial?.focus();

  const confirmBtn = overlay.querySelector<HTMLButtonElement>('[data-confirm]');
  confirmBtn?.addEventListener('click', async () => {
    if (!opts.onConfirm) { close(); return; }
    confirmBtn.disabled = true;
    err.classList.add('hidden');
    try {
      const result = await opts.onConfirm(body);
      if (result !== false) close();
    } catch (e) {
      err.textContent = e instanceof ApiError ? e.message : 'Something went wrong.';
      err.classList.remove('hidden');
    } finally {
      confirmBtn.disabled = false;
    }
  });
  return close;
}

// ---------------------------------------------------------------- Account / sign-out
function accountModal(): void {
  const user = getSessionUser();
  if (!user) return;
  modal({
    title: 'Your account',
    body: `
      <div class="space-y-4">
        <div class="rounded-xl border bg-background p-4">
          <p class="font-medium">${esc(user.name)}</p>
          <p class="text-sm text-muted-foreground">${esc(user.email)}</p>
        </div>
        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border bg-background p-4 text-sm">
          <span>AI-style summaries <span class="block text-xs text-muted-foreground">Extract a short summary for saved items</span></span>
          <input type="checkbox" data-summaries class="size-4" checked />
        </label>
        <div class="flex justify-between gap-2">
          <button type="button" data-signout class="h-9 rounded-md border border-input px-3 text-sm font-medium hover:bg-muted">Sign out</button>
          <button type="button" data-delete class="h-9 rounded-md border border-destructive/40 px-3 text-sm font-medium text-destructive hover:bg-destructive/10">Delete account</button>
        </div>
        <p data-status role="status" class="text-xs text-muted-foreground"></p>
      </div>`,
    extra: (root, close) => {
      const status = root.querySelector<HTMLElement>('[data-status]')!;
      root.querySelector<HTMLInputElement>('[data-summaries]')?.addEventListener('change', async (e) => {
        const on = (e.target as HTMLInputElement).checked;
        const res = await safe(() => api.toggleSummaries(on));
        status.textContent = res ? `Summaries ${res.enabled ? 'on' : 'off'}.` : 'Could not update setting.';
      });
      root.querySelector<HTMLButtonElement>('[data-signout]')?.addEventListener('click', async () => {
        await safe(() => api.logout());
        clearSession();
        close();
        location.reload();
      });
      root.querySelector<HTMLButtonElement>('[data-delete]')?.addEventListener('click', (e) => {
        const btn = e.currentTarget as HTMLButtonElement;
        if (btn.dataset.armed !== '1') {
          btn.dataset.armed = '1';
          btn.textContent = 'Click again to confirm';
          status.textContent = 'This deletes your account and all saved items.';
          return;
        }
        void (async () => {
          const res = await safe(() => api.deleteAccount());
          if (res) { clearSession(); close(); location.href = '/'; }
          else status.textContent = 'Could not delete the account.';
        })();
      });
    },
  });
}

function wireAccount(): void {
  document.querySelectorAll<HTMLElement>('button[aria-label="Sign in to your account"]').forEach((btn) => {
    const fresh = btn.cloneNode(true) as HTMLElement;
    btn.replaceWith(fresh);
    enable(fresh);
    if (isSignedIn()) {
      const user = getSessionUser();
      setLabel(fresh, user?.name ?? 'Account');
      fresh.setAttribute('aria-label', 'Your account');
      fresh.addEventListener('click', accountModal);
    } else {
      fresh.addEventListener('click', () => { location.href = '/auth/sign-in'; });
    }
  });
}
window.addEventListener('sauti:signed-out', () => wireAccount());

// ---------------------------------------------------------------- Library
let libraryResults: HTMLElement | null = null;
let libraryState: HTMLElement | null = null;

function showLibraryState(message: string, action?: { label: string; href?: string; run?: () => void }): void {
  libraryState?.replaceChildren(document.createTextNode(message));
  if (libraryState) libraryState.dataset.presentation = 'panel';
  libraryResults?.replaceChildren();
  if (!action || !libraryState) return;
  const control = action.href ? document.createElement('a') : document.createElement('button');
  control.className = 'madini-state-action';
  control.textContent = action.label;
  if (control instanceof HTMLAnchorElement) control.href = action.href!;
  if (action.run) control.addEventListener('click', action.run);
  libraryState.append(control);
}

function disclosure(label: string, className: string): HTMLDetailsElement {
  const details = document.createElement('details');
  details.className = className;
  const summary = document.createElement('summary');
  summary.textContent = label;
  details.append(summary);
  return details;
}

async function showDownloader(refresh: () => void): Promise<void> {
  const link = document.querySelector<HTMLAnchorElement>('main a[href="/capture"]');
  const heading = document.querySelector('main h1');
  const header = heading?.closest('main > div > div');
  if (!link || !header) return;

  const downloader = document.createElement('section');
  downloader.className = 'madini-library-downloader';
  downloader.setAttribute('aria-labelledby', 'madini-downloader-title');
  downloader.innerHTML = `<h2 id="madini-downloader-title">Download learning material</h2>
    <p>Paste a public link to a lecture, article, document, or other resource.</p>`;
  header.after(downloader);
  const search = header.querySelector('.madini-library-search');
  if (search) {
    search.classList.add('madini-search-after-downloader');
    document.querySelector('.madini-browser-toolbar')?.after(search);
  }
  link.remove();
  try {
    const { default: html } = await import('./pages/capture.html?raw');
    const form = new DOMParser().parseFromString(html, 'text/html').querySelector<HTMLFormElement>('main form');
    if (!form) throw new Error('Missing capture form');
    form.className = 'madini-inline-form';
    form.querySelector('[autofocus]')?.removeAttribute('autofocus');
    const submit = form.querySelector('button[type="submit"]');
    if (submit) submit.textContent = 'Save to Library';
    downloader.append(form);
    void connectCapture(form, refresh);
  } catch {
    const fallback = document.createElement('a');
    fallback.href = '/capture';
    fallback.className = 'madini-state-action';
    fallback.textContent = 'Open downloader';
    downloader.append(fallback);
  }
}

async function connectLibrary(): Promise<void> {
  const template = document.querySelector<HTMLElement>('main article');
  if (!template?.parentElement) return;
  if (new URLSearchParams(location.search).get('sample') === '1') {
    mark('demo');
    setText('main h1', 'Sample library');
    const note = document.createElement('p');
    note.className = 'madini-library-state';
    note.textContent = 'These examples show how saved resources, source credit, and capture statuses appear in Madini.';
    document.querySelector('main h1')?.after(note);
    const search = document.querySelector('input[placeholder*="Search"]');
    search?.closest('div.relative')?.setAttribute('hidden', '');
    document.querySelector('main aside')?.setAttribute('hidden', '');
    document.querySelectorAll('main button').forEach((button) => button.setAttribute('hidden', ''));
    document.querySelectorAll('main article').forEach((card) => {
      card.classList.add('madini-resource');
      card.querySelectorAll('a[aria-label="Open original"]').forEach((link) => link.remove());
    });
    return;
  }
  const container = template.parentElement;
  container.querySelectorAll('article').forEach((card) => card.remove());
  libraryState = document.createElement('div');
  libraryState.className = 'madini-library-state';
  libraryState.setAttribute('role', 'status');
  libraryResults = document.createElement('div');
  libraryResults.className = 'madini-library-results';
  container.append(libraryState, libraryResults);
  const header = Array.from(document.querySelectorAll('main p')).find((p) => /items, searchable/.test(p.textContent ?? ''));
  if (header) header.remove();
  const search = document.querySelector<HTMLInputElement>('input[placeholder*="Search"]');
  if (search) {
    search.placeholder = 'Search your library';
    search.setAttribute('aria-label', 'Search your library');
    search.maxLength = 200;
    const searchField = search.closest('div.relative');
    const heading = document.querySelector('main h1');
    if (searchField && heading) { searchField.classList.add('madini-library-search'); heading.after(searchField); }
  }

  const list = Array.from(document.querySelectorAll('aside div.flex.gap-1')).find((node) => node.querySelector('button .truncate'));
  list?.classList.add('madini-collections');
  list?.replaceChildren();
  if (!isSignedIn()) {
    if (search) search.disabled = true;
    document.querySelectorAll('main button').forEach((button) => {
      if (button.textContent?.trim() !== 'Save a link') button.setAttribute('hidden', '');
    });
    document.querySelector('main aside')?.setAttribute('hidden', '');
    showLibraryState('Sign in to see the resources you saved.', { label: 'Sign in', href: '/auth/sign-in' });
    mark('demo');
    return;
  }

  let collectionId: number | undefined;
  let kind: string | undefined;
  let status: string | undefined;
  let requestId = 0;
  let timer: number | undefined;
  async function refresh(append = false, page = 1): Promise<void> {
    const id = ++requestId;
    const query = search?.value.trim() ?? '';
    if (!append) showLibraryState('Loading your library…');
    try {
      const filters = { collection_id: collectionId, kind, status };
      const response = query ? await api.savesSearch(query, filters) : await api.saves({ ...filters, page, per_page: PAGE_SIZE });
      if (id !== requestId) return;
      mark('live');
      const total = response.total ?? response.items.length;
      if (!total) {
        if (query || collectionId || kind || status) showLibraryState('No resources match these filters.');
        else showLibraryState('Your saved links will appear here.');
        return;
      }
      if (libraryState) {
        libraryState.dataset.presentation = 'count';
        libraryState.textContent = query || collectionId || kind || status
          ? `${total} ${total === 1 ? 'result' : 'results'}` : 'Recent saves';
      }
      renderLibraryCards(response.items, append);
      if (!query && page * PAGE_SIZE < total) {
        const more = document.createElement('button');
        more.type = 'button';
        more.className = 'madini-state-action';
        more.textContent = 'Load more';
        more.addEventListener('click', () => { more.remove(); void refresh(true, page + 1); });
        libraryResults?.append(more);
      }
    } catch (error) {
      if (id !== requestId) return;
      mark('error');
      if (error instanceof ApiError && error.status === 401) {
        showLibraryState('Your session ended. Sign in to continue.', { label: 'Sign in', href: '/auth/sign-in' });
      } else showLibraryState('We couldn’t load your resources.', { label: 'Retry', run: () => void refresh() });
    }
  }
  search?.addEventListener('input', () => {
    ++requestId;
    window.clearTimeout(timer);
    timer = window.setTimeout(() => void refresh(), 250);
  });
  const kinds: Record<string, string> = { Video: 'video', Audio: 'audio', Articles: 'article', PDFs: 'pdf', Documents: 'document', Images: 'image', Links: 'link', Posts: 'post' };
  const statuses: Record<string, string> = { Ready: 'ready', 'Link only': 'link_only', Failed: 'failed' };
  const existingFilters = Array.from(document.querySelectorAll<HTMLButtonElement>('main button'));
  const filterRow = existingFilters.find((button) => button.textContent?.trim() === 'All types')?.parentElement;
  const typeRow = document.createElement('div');
  typeRow.className = 'madini-library-type-row';
  typeRow.setAttribute('aria-label', 'Resource type');
  const filterButtons = ['All types', ...Object.keys(kinds), ...Object.keys(statuses)].map((label) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    if (label in statuses) filterRow?.append(button);
    else typeRow.append(button);
    return button;
  });
  existingFilters.forEach((button) => {
    if (['All types', 'Video', 'Podcast', 'Article', 'PDF', 'Image', ...Object.keys(statuses)].includes(button.textContent?.trim() ?? '')) button.remove();
  });
  container.before(typeRow);
  function updateFilters(): void {
    filterButtons.forEach((button) => {
      const label = button.textContent?.trim() ?? '';
      button.setAttribute('aria-pressed', String(label === 'All types' ? !kind : !!(kinds[label] && kinds[label] === kind || statuses[label] && statuses[label] === status)));
    });
  }
  filterButtons.forEach((button) => button.classList.add('madini-filter'));
  updateFilters();
  filterButtons.forEach((button) => button.addEventListener('click', () => {
    const label = button.textContent?.trim() ?? '';
    if (statuses[label]) status = status === statuses[label] ? undefined : statuses[label];
    else kind = kinds[label];
    updateFilters();
    void refresh();
  }));

  const libraryBody = container.parentElement?.parentElement;
  libraryBody?.classList.add('madini-simple-library');
  container.className = 'madini-library-content';
  const toolbar = document.createElement('div');
  toolbar.className = 'madini-browser-toolbar';
  const title = document.createElement('h2');
  title.textContent = 'Saved material';
  toolbar.append(title);
  const view = document.createElement('div');
  view.className = 'madini-view-switch';
  view.setAttribute('role', 'group');
  view.setAttribute('aria-label', 'Library layout');
  for (const mode of ['Grid', 'List']) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = mode;
    button.setAttribute('aria-pressed', String(mode === 'Grid'));
    button.addEventListener('click', () => {
      libraryResults?.classList.toggle('madini-view-list', mode === 'List');
      view.querySelectorAll('button').forEach((control) => control.setAttribute('aria-pressed', String(control === button)));
    });
    view.append(button);
  }
  toolbar.append(view);
  typeRow.before(toolbar);
  const filtersPanel = disclosure('Filters and collections', 'madini-library-disclosure');
  const filterToolbar = document.createElement('div');
  filterToolbar.className = 'madini-filter-toolbar';
  typeRow.before(filterToolbar);
  filterToolbar.append(typeRow, filtersPanel);
  if (filterRow) filtersPanel.append(filterRow);
  if (list?.parentElement) filtersPanel.append(list.parentElement);
  const tools = disclosure('Library tools', 'madini-library-disclosure');
  container.after(tools);
  const exportButton = findByText('button', 'Export');
  if (exportButton) tools.append(exportButton);
  const storage = libraryBody?.querySelector('aside');
  if (storage) tools.append(storage);
  container.parentElement?.querySelectorAll<HTMLElement>(':scope > .rounded-2xl').forEach((panel) => {
    if (panel.textContent?.includes('This device')) panel.remove();
  });
  void showDownloader(() => {
    if (search) search.value = '';
    collectionId = kind = status = undefined;
    list?.querySelectorAll('[aria-pressed]').forEach((button, index) => button.setAttribute('aria-pressed', String(index === 0)));
    updateFilters();
    void refresh();
  });

  // A learner with an unfinished shelf gets a direct route back to it.
  void api.learnDashboard().then((dashboard) => {
    if (!container.isConnected) return;
    const next = dashboard.learning.find((entry) => entry.percent < 100 && entry.totalLessons > 0);
    if (!next) return;
    const resume = document.createElement('a');
    resume.className = 'madini-resume-link';
    resume.href = `/shelves/${next.path.id}`;
    resume.textContent = `Continue learning · ${next.path.title}`;
    tools.after(resume);
  }).catch(() => {});

  const metadata = Promise.all([safe(() => api.collections()), safe(() => api.saveUsage())]);
  void refresh();
  wireLibraryActions(list);
  const [collections, usage] = await metadata;
  if (usage) updateUsage(usage.used, usage.limit, usage.deliveredBytes);
  if (!list || !collections) return;

  for (const collection of [{ id: 0, name: 'Everything', itemCount: null }, ...collections.collections]) {
    const row = document.createElement('div');
    row.className = 'madini-collection';
    const select = document.createElement('button');
    select.type = 'button';
    select.textContent = collection.itemCount === null ? collection.name : `${collection.name} · ${collection.itemCount}`;
    select.setAttribute('aria-pressed', String(!collection.id));
    select.addEventListener('click', () => {
      collectionId = collection.id || undefined;
      list.querySelectorAll('[aria-pressed]').forEach((button) => button.setAttribute('aria-pressed', String(button === select)));
      void refresh();
    });
    row.append(select);
    if (collection.id) {
      const remove = document.createElement('button');
      remove.type = 'button';
      remove.textContent = '×';
      remove.setAttribute('aria-label', `Delete collection ${collection.name}`);
      remove.addEventListener('click', () => modal({
        title: 'Delete collection?',
        body: `<p>Delete “${esc(collection.name)}”? The saved items will stay in your library.</p>`,
        confirmLabel: 'Delete',
        danger: true,
        onConfirm: async () => {
          await api.deleteCollection(collection.id);
          if (collectionId === collection.id) {
            collectionId = undefined;
            list.querySelector('[aria-pressed]')?.setAttribute('aria-pressed', 'true');
          }
          remove.closest('.madini-collection')?.remove();
          void refresh();
        },
      }));
      row.append(remove);
    }
    list.append(row);
  }
}

function updateUsage(used: number, limit: number, delivered?: number): void {
  const pct = Math.max(1, Math.min(100, (used / limit) * 100));
  // Target only the usage widget spans — collection counts also use font-mono.
  const spans = Array.from(document.querySelectorAll('aside span.font-mono.text-muted-foreground'));
  if (spans[0]) spans[0].textContent = `${fmtBytes(used)} of ${fmtBytes(limit)}`;
  if (spans[1]) spans[1].textContent = delivered === undefined ? '—' : fmtBytes(delivered);
  const bar = document.querySelector<HTMLElement>('aside div.h-full.rounded-full.bg-primary') ?? document.querySelector<HTMLElement>('#usage-bar');
  if (bar) bar.style.width = `${pct}%`;
  const cloud = document.querySelector<HTMLElement>('#usage-cloud');
  if (cloud) cloud.textContent = `${fmtBytes(used)} of ${fmtBytes(limit)}`;
  const dev = document.querySelector<HTMLElement>('#usage-device');
  if (dev) dev.textContent = delivered === undefined ? '—' : fmtBytes(delivered);
}

function renderLibraryCards(items: SaveRecord[], append: boolean): void {
  const container = libraryResults;
  if (!container) return;
  const cards = items.map((item) => {
    const card = document.createElement('article');
    card.className = 'madini-resource madini-resource-row';
    const credit = [...new Set([item.creator, item.platform].filter(Boolean))].join(' · ');
    const date = fmtDate(item.savedAt ?? item.capturedAt);
    card.dataset.kind = item.kind;
    const format = KIND_LABEL[item.kind] ?? item.kind;
    card.innerHTML = `<div class="madini-resource-label">
      <span class="madini-format-label">${esc(format)}</span>
      <span class="madini-resource-status" data-capture-status="${esc(item.status)}">${esc(STATUS_LABEL[item.status] ?? item.status)}</span>
    </div>
    <div class="madini-resource-title">
      <h3><a href="/library/${encodeURIComponent(item.id)}">${esc(item.title)}</a></h3>
      ${credit ? `<p>${esc(credit)}</p>` : ''}
    </div>
    ${item.snippet ? `<p class="madini-resource-snippet">${esc(item.snippet)}</p>` : ''}
    ${date ? `<p class="madini-resource-date">${esc(date)}</p>` : ''}`;
    return card;
  });
  if (append) container.append(...cards);
  else container.replaceChildren(...cards);
}

function wireLibraryActions(collections: Element | undefined): void {
  // Export -> poll until ready, then download
  const exportBtn = findByText('button', 'Export');
  exportBtn?.classList.add('madini-export');
  enable(exportBtn);
  let exportState: HTMLParagraphElement | undefined;
  exportBtn?.addEventListener('click', async () => {
    if (!(exportBtn instanceof HTMLButtonElement)) return;
    exportBtn.disabled = true;
    exportState?.remove();
    const state = document.createElement('p');
    exportState = state;
    state.setAttribute('role', 'status');
    exportBtn.parentElement?.append(state);
    try {
      const { export: job } = await api.createExport();
      state.textContent = 'Preparing your export…';
      for (let attempt = 0; attempt < 30; attempt++) {
        await new Promise((resolve) => window.setTimeout(resolve, 1500));
        const { export: current } = await api.exportStatus(job.id);
        if (current.status === 'failed') throw new Error(current.failureReason ?? 'Export failed.');
        if (current.status !== 'ready') continue;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'madini-state-action';
        button.textContent = 'Download ZIP';
        button.addEventListener('click', async () => {
          button.disabled = true;
          const file = await safe(() => api.downloadExport(job.id));
          if (file) {
            const url = URL.createObjectURL(file);
            const link = document.createElement('a');
            link.href = url;
            link.download = `madini-library-${job.id}.zip`;
            link.click();
            window.setTimeout(() => URL.revokeObjectURL(url), 30000);
          }
          button.disabled = false;
        });
        state.replaceChildren(document.createTextNode('Includes your library details and available cloud files. Download temporarily stored videos from their item pages.'), button);
        return;
      }
      state.textContent = 'Your export is still being prepared.';
    } catch (error) {
      state.textContent = error instanceof Error ? error.message : 'Export failed.';
    } finally {
      exportBtn.disabled = false;
    }
  });

  // New collection -> real dialog
  const newCol = findByText('button', 'New collection');
  enable(newCol);
  const openCollectionDialog = () => {
    modal({
      title: 'New collection',
      body: `<label class="block text-sm font-medium">Name</label><input name="name" required maxlength="60" class="mt-2 h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" placeholder="e.g. Biology 201" /><p class="pt-1 text-xs text-muted-foreground">Collections group saved items so you can find them faster.</p>`,
      confirmLabel: 'Create',
      onConfirm: async (root) => {
        const name = root.querySelector<HTMLInputElement>('input[name=name]')?.value.trim();
        if (!name) { throw new ApiError(422, 'Enter a name.'); }
        const res = await safe(() => api.createCollection(name));
        if (!res) throw new ApiError(500, 'Could not create the collection.');
        toast(`Created “${res.collection.name}”`);
        location.reload();
      },
    });
  };
  newCol?.addEventListener('click', openCollectionDialog);
  if (collections) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'madini-field madini-mobile-collection';
    button.textContent = 'New collection';
    button.addEventListener('click', openCollectionDialog);
    const title = collections.previousElementSibling;
    if (title) {
      const toolbar = document.createElement('div');
      toolbar.className = 'madini-collections-toolbar';
      title.before(toolbar);
      toolbar.append(title, button);
    } else collections.before(button);
  }
}

// ---------------------------------------------------------------- Capture
const CAPTURE_DRAFT = 'madini-capture-draft';

function afterSignIn(): string {
  return sessionStorage.getItem(CAPTURE_DRAFT) ? '/capture' : '/library';
}

async function connectCapture(form = document.querySelector<HTMLFormElement>('main form'), onSaved?: () => void): Promise<void> {
  const input = form?.querySelector<HTMLInputElement>('#capture-link');
  const submit = form?.querySelector<HTMLButtonElement>('button[type="submit"]');
  if (!form || !input || !submit) return;

  const collection = document.createElement('select');
  collection.className = 'madini-field';
  collection.setAttribute('aria-label', 'File in collection');
  collection.append(new Option('No collection', ''));
  form.querySelector('[role="combobox"]')?.replaceWith(collection);
  const audio = document.createElement('input');
  audio.type = 'checkbox';
  audio.name = 'audio_only';
  form.querySelector('[role="switch"]')?.replaceWith(audio);
  const options = audio.closest('label')?.parentElement;
  if (options?.contains(collection)) {
    const details = document.createElement('details');
    details.className = 'madini-disclosure';
    const summary = document.createElement('summary');
    summary.textContent = 'Capture options';
    options.before(details);
    details.append(summary, options);
  }
  const exampleHeading = Array.from(form.querySelectorAll('p')).find((node) => node.textContent?.trim() === 'Try an example');
  if (onSaved && exampleHeading?.parentElement) {
    exampleHeading.parentElement.remove();
  } else if (exampleHeading?.parentElement && exampleHeading.nextElementSibling) {
    const examples = document.createElement('details');
    examples.className = 'madini-disclosure';
    const summary = document.createElement('summary');
    summary.textContent = 'Try an example';
    exampleHeading.before(examples);
    examples.append(summary, exampleHeading.nextElementSibling);
    exampleHeading.remove();
  }
  const feedback = document.createElement('div');
  feedback.className = 'madini-capture-result';
  feedback.setAttribute('role', 'status');
  feedback.id = 'capture-feedback';
  input.setAttribute('aria-describedby', feedback.id);
  submit.parentElement?.after(feedback);
  input.value = sessionStorage.getItem(CAPTURE_DRAFT) ?? input.value;

  let saving = false;
  const updateSubmit = (): void => {
    input.setAttribute('aria-invalid', 'false');
    if (!saving && input.value.trim()) enable(submit);
    else submit.disabled = true;
  };
  updateSubmit();
  input.addEventListener('input', updateSubmit);
  Array.from(form.querySelectorAll('button')).find((button) => button.textContent?.trim() === 'Paste')?.addEventListener('click', async () => {
    try {
      input.value = await navigator.clipboard.readText();
      updateSubmit();
    } catch {
      feedback.textContent = 'Paste the link directly into the field.';
      input.focus();
    }
  });
  for (const button of form.querySelectorAll<HTMLButtonElement>('button[type="button"]')) {
    const example = button.textContent?.trim() ?? '';
    if (!/^(www\.|soundcloud|example\.org|open\.spotify)/.test(example)) continue;
    button.addEventListener('click', () => { input.value = `https://${example}`; updateSubmit(); });
  }
  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (saving || submit.disabled) return;
    const url = input.value.trim();
    try {
      if (!['https:', 'http:'].includes(new URL(url).protocol)) throw new Error();
    } catch {
      input.setAttribute('aria-invalid', 'true');
      feedback.textContent = 'Enter a full web address starting with https:// or http://.';
      input.focus();
      return;
    }
    if (!isSignedIn()) {
      sessionStorage.setItem(CAPTURE_DRAFT, url);
      location.href = '/auth/sign-in';
      return;
    }
    saving = true;
    submit.disabled = true;
    feedback.dataset.state = 'pending';
    feedback.textContent = 'Adding this link to your Library…';
    try {
      const preview = await api.previewSave(url).catch(() => null);
      const result = await api.createSave({
        url, title: (preview?.title ?? url).slice(0, 200), kind: preview?.kind ?? 'link',
        source_type: preview?.kind === 'video' ? 'captured' : 'link',
        ...(collection.value ? { collection_id: Number(collection.value) } : {}),
        ...(audio.checked ? { quality: 'audio_only' } : {}),
      });
      const link = document.createElement('a');
      link.href = `/library/${result.item.id}`;
      link.textContent = 'View saved item';
      link.className = 'madini-state-action';
      const status = STATUS_LABEL[result.item.status] ?? result.item.status;
      feedback.dataset.state = 'saved';
      feedback.replaceChildren(document.createTextNode(result.duplicate ? `Already in Library · ${status}` : `Added to Library · ${status}`), link);
      input.value = '';
      sessionStorage.removeItem(CAPTURE_DRAFT);
      onSaved?.();
    } catch (error) {
      feedback.dataset.state = 'error';
      feedback.textContent = error instanceof ApiError ? error.fields.url ?? error.message : 'We couldn’t save this link. Try again.';
    } finally {
      saving = false;
      updateSubmit();
    }
  });
  if (isSignedIn()) {
    const result = await safe(() => api.collections());
    for (const item of result?.collections ?? []) collection.append(new Option(item.name, String(item.id)));
  }
  if (!onSaved) mark('live');
}

function connectExplore(): void {
  const main = document.querySelector('main');
  if (!main) return;
  const content = document.createElement('div');
  content.className = 'madini-explore';
  content.innerHTML = `<h1>Explore</h1><div class="madini-explore-grid">
    <a class="madini-shelf-card" href="/feed"><h2>Feed</h2><p>Discover resources shared by other learners.</p><span class="madini-shelf-open">Browse the feed →</span></a>
    <a class="madini-shelf-card" href="/communities"><h2>Communities</h2><p>Find topic-based communities and discuss shared resources.</p><span class="madini-shelf-open">Browse communities →</span></a>
  </div>`;
  main.replaceChildren(content);
}

// ---------------------------------------------------------------- Feed
let feedTemplate: HTMLElement | null = null;
let feedContainer: HTMLElement | null = null;
let allFeedPosts: Post[] = [];

async function connectFeed(): Promise<void> {
  mark('loading');
  const [postsRes, authorsRes, categoriesRes, trendingRes, publicationsRes] = await Promise.all([
    safe(() => api.posts()),
    safe(() => api.authors()),
    safe(() => api.categories()),
    safe(() => api.trending()),
    safe(() => api.publications()),
  ]);
  mark(postsRes ? 'live' : 'demo');

  const chips = Array.from(document.querySelectorAll<HTMLElement>('button')).filter((b) => /^#/.test(b.textContent?.trim() ?? ''));
  if (chips.length && (categoriesRes || trendingRes)) {
    const names = (trendingRes?.map((t) => `#${t.tag}`) ?? categoriesRes?.map((c) => `#${c.name.toLowerCase()}`) ?? []).slice(0, 8);
    const tmpl = chips[0];
    const parent = tmpl.parentElement;
    if (parent) {
      const built = names.map((n) => { const c = tmpl.cloneNode(true) as HTMLElement; c.textContent = n; return c; });
      chips.forEach((c) => c.remove());
      parent.append(...built);
      // Hashtag chips now filter through the API's ?tag= support.
      built.forEach((chip) => {
        const tag = chip.textContent?.trim().replace(/^#/, '') ?? '';
        if (!tag) return;
        chip.addEventListener('click', async () => {
          const res = await safe(() => api.posts({ tag }));
          if (res) { allFeedPosts = res; renderFeedPosts(res.slice(0, PAGE_SIZE), []); }
        });
      });
    }
  }

  if (authorsRes?.length) {
    const list = document.querySelector('aside ul');
    if (list) {
      const tmpl = list.querySelector('li')?.cloneNode(true) as HTMLElement | undefined;
      if (tmpl) {
        const built = authorsRes.slice(0, 4).map((a) => {
          const c = tmpl.cloneNode(true) as HTMLElement;
          const ps = c.querySelectorAll('p');
          if (ps[0]) ps[0].textContent = a.name;
          if (ps[1]) ps[1].textContent = a.bio ?? a.stats ?? '';
          const btn = c.querySelector('button');
          if (btn) { btn.textContent = a.following ? 'Following' : 'Follow'; btn.dataset.handle = a.handle; btn.dataset.following = String(!!a.following); }
          return c;
        });
        list.replaceChildren(...built);
        list.querySelectorAll<HTMLButtonElement>('button[data-handle]').forEach((b) => {
          b.addEventListener('click', async () => {
            const on = b.dataset.following === 'true';
            const res = await safe(() => on ? api.unfollow(b.dataset.handle!) : api.follow(b.dataset.handle!));
            if (res) { b.dataset.following = String(res.following); b.textContent = res.following ? 'Following' : 'Follow'; }
          });
        });
      }
    }
  }

  allFeedPosts = postsRes ?? [];
  renderFeedPosts(allFeedPosts.slice(0, PAGE_SIZE), publicationsRes?.publications ?? []);
  wireFeedControls();
}

type ResourceCredit = Pick<Publication, 'id' | 'title' | 'creator' | 'platform' | 'sourceUrl'>;

function creditedResourceCard(credit: ResourceCredit, sharedBy?: string | null, note?: string | null): HTMLElement {
  const card = document.createElement('article');
  card.className = 'madini-credit-card rounded-2xl border bg-card p-5';
  card.dataset.publicationId = String(credit.id);
  card.innerHTML = `<p class="text-sm text-muted-foreground">Shared by ${esc(sharedBy ?? 'a Madini member')}</p>
    <h2 class="font-serif text-xl">${esc(credit.title)}</h2>
    <p class="text-sm">${esc([credit.creator, credit.platform].filter(Boolean).join(' · '))}</p>`;
  if (note) {
    const text = document.createElement('p');
    text.textContent = note;
    card.append(text);
  }
  const source = webUrl(credit.sourceUrl);
  if (source) {
    const link = document.createElement('a');
    link.href = source;
    link.textContent = 'Open source';
    card.append(link);
  }
  const save = document.createElement('button');
  save.type = 'button';
  save.className = 'madini-state-action';
  save.textContent = 'Save to Library';
  save.addEventListener('click', async () => {
    if (!isSignedIn()) { location.href = '/auth/sign-in'; return; }
    save.disabled = true;
    const result = await safe(() => api.savePublication(credit.id));
    if (result) save.textContent = 'In your library';
    else save.disabled = false;
  });
  card.append(save);
  return card;
}

function renderFeedPosts(posts: Post[], publications: Publication[]): void {
  const cards = Array.from(document.querySelectorAll('article'));
  const first = cards[0];
  if (!feedContainer) feedContainer = first?.parentElement ?? null;
  const container = feedContainer;
  if (!container) return;
  if (!feedTemplate && first) feedTemplate = (cards.find((card) => !card.querySelector('blockquote, img')) ?? first).cloneNode(true) as HTMLElement;
  container.querySelector('[data-feed-more]')?.remove();
  container.querySelector('[data-feed-empty]')?.remove();

  const built = posts.map((post) => cloneCard(container, feedTemplate!, (c) => {
    const name = post.author?.name ?? post.handle;
    const initials = name.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase();
    const header = c.querySelector('header');
    if (header) {
      const avatar = header.querySelector('[data-slot="avatar-fallback"]');
      if (avatar) avatar.textContent = initials;
      const nameLink = header.querySelector<HTMLAnchorElement>('div.min-w-0 > a');
      if (nameLink) { nameLink.textContent = name; nameLink.href = `/people/${post.handle}`; }
      const handleLine = header.querySelector('div.min-w-0 > p');
      if (handleLine) handleLine.textContent = `@${post.handle} · ${fmtDate(post.date)}${post.source ? ' · shared from their library' : ''}`;
      header.querySelectorAll<HTMLAnchorElement>('a[aria-label]').forEach((a) => { a.setAttribute('aria-label', `${name}'s profile`); a.href = `/people/${post.handle}`; });
    }
    const body = c.querySelector('p.leading-relaxed');
    if (body) body.textContent = post.body;

    const tagBtns = Array.from(c.querySelectorAll<HTMLElement>('button')).filter((b) => /^#/.test(b.textContent?.trim() ?? ''));
    const tags = (post.tags ?? []).slice(0, 3);
    tagBtns.forEach((b, i) => { if (tags[i]) b.textContent = `#${tags[i]}`; else b.remove(); });

    const footer = c.querySelector('footer');
    if (footer) {
      const btns = footer.querySelectorAll('button');
      setLabel(btns[0] ?? null, String(post.likes));
      setLabel(btns[1] ?? null, String(post.comments));
      btns.forEach((b) => { b.dataset.postId = post.id; });
    }
    c.id = `post-${post.id}`;
    c.dataset.postId = post.id;
    c.dataset.liked = String(!!post.liked);

    c.querySelectorAll('blockquote, figure, img').forEach((n) => {
      const block = n.closest('div.rounded-2xl, div.rounded-lg, div.rounded-xl, figure');
      (block ?? n).remove();
    });
    c.querySelectorAll('div.space-y-3.rounded-2xl').forEach((n) => n.remove());
  }));
  built.push(...publications.map((publication) => creditedResourceCard(publication, publication.owner, publication.note)));
  container.querySelectorAll(':scope > article').forEach((card) => card.remove());
  container.append(...built);
  if (!built.length) {
    const empty = document.createElement('p');
    empty.dataset.feedEmpty = '';
    empty.textContent = 'No resources to show yet.';
    container.append(empty);
  }


  // Load more
  if (allFeedPosts.length > posts.length) {
    const more = document.createElement('button');
    more.type = 'button';
    more.className = 'w-full rounded-xl border bg-card p-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground';
    more.dataset.feedMore = '';
    more.textContent = `Load more (${allFeedPosts.length - posts.length} remaining)`;
    more.addEventListener('click', () => renderFeedPosts(allFeedPosts, publications));
    container.appendChild(more);
  }

  container.querySelectorAll<HTMLElement>('article[data-post-id]').forEach((card) => {
    const id = card.dataset.postId!;
    const footer = card.querySelector('footer');
    const btns = Array.from(footer?.querySelectorAll<HTMLButtonElement>('button') ?? []);
    const likeBtn = btns.find((b) => b.hasAttribute('aria-pressed')) ?? btns[0];
    const saveBtn = btns.find((b) => /^(Save|In your library)$/.test(b.textContent?.trim() ?? ''));
    const copyBtn = btns.find((b) => /Copy link/.test(b.textContent ?? ''));

    likeBtn?.addEventListener('click', async () => {
      const liked = card.dataset.liked === 'true';
      const res = await safe(() => liked ? api.unlike(id) : api.like(id));
      if (res) { card.dataset.liked = String(res.liked); setLabel(likeBtn, String(res.likes)); likeBtn.setAttribute('aria-pressed', String(res.liked)); }
    });
    saveBtn?.addEventListener('click', async () => {
      if (!isSignedIn()) { location.href = '/auth/sign-in'; return; }
      const result = await safe(() => api.savePost(id));
      if (result) { setLabel(saveBtn, 'In your library'); toast(result.duplicate ? 'Already in your library' : 'Saved to your library'); }
    });
    copyBtn?.addEventListener('click', async () => {
      const link = `${location.origin}/feed#post-${id}`;
      try { await navigator.clipboard.writeText(link); toast('Link copied'); }
      catch { toast(link, 'ok'); }
    });
  });
}

function wireFeedControls(): void {
  const shareBtn = findByText('button', 'Share');
  enable(shareBtn);
  shareBtn?.addEventListener('click', () => {
    modal({
      title: 'Share something you learned',
      body: `<label class="block text-sm font-medium">Note</label><textarea name="body" required maxlength="5000" rows="4" class="mt-2 w-full rounded-md border border-input bg-transparent p-3 text-sm" placeholder="What did you take away from it?"></textarea>
             <label class="block pt-3 text-sm font-medium">Tags <span class="text-xs font-normal text-muted-foreground">(comma separated, up to 6)</span></label><input name="tags" class="mt-2 h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" placeholder="biology, focus" />`,
      confirmLabel: 'Share',
      onConfirm: async (root) => {
        const body = root.querySelector<HTMLTextAreaElement>('textarea[name=body]')?.value.trim();
        if (!body) throw new ApiError(422, 'Write a short note first.');
        const tags = (root.querySelector<HTMLInputElement>('input[name=tags]')?.value ?? '').split(',').map((t) => t.trim()).filter(Boolean).slice(0, 6);
        const res = await safe(() => api.createPost({ body, kind: 'text', tags }));
        if (!res) throw new ApiError(500, 'Could not share.');
        toast('Shared with credit.');
        location.reload();
      },
    });
  });
}

// ---------------------------------------------------------------- Shelves
async function connectShelves(): Promise<void> {
  const cards = Array.from(document.querySelectorAll<HTMLElement>('main button')).filter((button) => button.querySelector('h3'));
  const container = cards[0]?.parentElement;
  if (!container) return;
  const status = document.createElement('p');
  status.setAttribute('role', 'status');
  container.replaceChildren(status);
  if (!isSignedIn()) {
    status.textContent = 'Sign in to create or follow a shelf.';
    const link = document.createElement('a');
    link.href = '/auth/sign-in';
    link.className = 'madini-state-action';
    link.textContent = 'Sign in';
    container.append(link);
    mark('demo');
    return;
  }
  mark('loading');
  const res = await safe(() => api.learnDashboard());
  if (!res) {
    status.textContent = 'Couldn’t load shelves. Reload to try again.';
    mark('error');
    return;
  }
  mark('live');
  container.className = 'madini-shelf-sections';
  container.replaceChildren();
  const progress = new Map(res.learning.map((entry) => [entry.path.id, entry]));
  const owned = new Set((res.owned ?? []).map((path) => path.id));
  const sections = [
    { title: 'Continue learning', paths: res.learning.filter((entry) => entry.percent < 100).map((entry) => entry.path) },
    { title: 'Your shelves', paths: (res.owned ?? []).filter((path) => !progress.has(path.id) || progress.get(path.id)?.percent === 100) },
    { title: 'Completed', paths: res.learning.filter((entry) => entry.percent === 100 && !owned.has(entry.path.id)).map((entry) => entry.path) },
    { title: 'Discover shelves', paths: res.discover.filter((path) => !progress.has(path.id)) },
  ];
  for (const section of sections) {
    if (!section.paths.length) continue;
    const group = document.createElement('section');
    const heading = document.createElement('h2');
    heading.textContent = section.title;
    const grid = document.createElement('div');
    grid.className = 'madini-shelf-grid';
    for (const shelf of section.paths) {
      const entry = progress.get(shelf.id);
      const count = entry?.totalLessons ?? shelf.lessonCount;
      const card = document.createElement('a');
      card.href = `/shelves/${shelf.id}`;
      card.className = 'madini-shelf-card';
      const audience = shelf.visibility === 'public' ? 'Public' : shelf.visibility === 'community' ? 'Community' : 'Private';
      card.innerHTML = `<div class="madini-shelf-meta"><span>${esc(shelf.subject || audience)}</span><span>${count} ${count === 1 ? 'lesson' : 'lessons'}</span></div>
        <h3>${esc(shelf.title)}</h3>
        ${shelf.description ? `<p>${esc(shelf.description)}</p>` : ''}
        ${entry && count > 0 ? `<div class="madini-shelf-progress"><progress value="${entry.completedLessons}" max="${count}" aria-label="Lessons completed"></progress><span>${entry.completedLessons} of ${count} complete</span></div>` : ''}
        <span class="madini-shelf-open">${entry && entry.percent < 100 ? 'Resume shelf' : 'Open shelf'} <span aria-hidden="true">→</span></span>`;
      grid.append(card);
    }
    group.append(heading, grid);
    container.append(group);
  }

  const newBtn = findByText('button', 'New shelf');
  enable(newBtn);
  newBtn?.addEventListener('click', newShelfModal);
  if (!container.childElementCount) {
    status.className = 'madini-library-state';
    status.dataset.presentation = 'panel';
    status.textContent = 'Create a shelf to organize your resources into lessons.';
    container.append(status);
  }
}

function newShelfModal(): void {
  modal({
    title: 'New shelf',
    body: `<label class="block text-sm font-medium">Title</label><input name="title" required maxlength="120" class="mt-2 h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" placeholder="e.g. Quantum mechanics, gently" />
           <label class="block pt-3 text-sm font-medium">Description</label><textarea name="description" rows="2" maxlength="1000" class="mt-2 w-full rounded-md border border-input bg-transparent p-3 text-sm"></textarea>
           <label class="block pt-3 text-sm font-medium">Subject</label><input name="subject" class="mt-2 h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" placeholder="Physics" />`,
    confirmLabel: 'Create shelf',
    onConfirm: async (root) => {
      const title = root.querySelector<HTMLInputElement>('input[name=title]')?.value.trim();
      if (!title) throw new ApiError(422, 'Enter a title.');
      const description = root.querySelector<HTMLTextAreaElement>('textarea[name=description]')?.value.trim();
      const subject = root.querySelector<HTMLInputElement>('input[name=subject]')?.value.trim();
      const res = await safe(() => api.createLearningPath({ title, description, subject }));
      if (!res) throw new ApiError(500, 'Could not create the shelf.');
      toast(`Created “${res.path.title}”`);
      location.reload();
    },
  });
}

// ---------------------------------------------------------------- Communities
function actionLabel(cm: Community): string {
  if (cm.membership === 'member') return 'Member';
  if (cm.membership === 'requested') return 'Requested';
  if (cm.visibility === 'invite_only') return 'Invite only';
  return 'Request to join';
}

interface CommunityPost {
  id: number;
  body: string | null;
  author: string | null;
  createdAt: string;
  credit?: ResourceCredit | null;
  comments?: Array<{ id: number; body: string; author: string; createdAt: string }>;
}

const communityColors = ['#287a69', '#6d5bd0', '#397e9d', '#a65f7c', '#986132', '#4b7c4e'];

function communityMark(community: Community): string {
  const initials = community.name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0]).join('').toUpperCase();
  return `<span class="room-mark" aria-hidden="true">${esc(initials)}</span>`;
}

async function connectCommunities(): Promise<void> {
  const main = document.querySelector('main');
  if (!main) return;
  main.innerHTML = `<div class="room-page">
    <div class="room-search"><input type="search" aria-label="Search communities" placeholder="Search communities"></div>
    <section class="room-hero"><div><h1>Curiosity is better<br>when it’s shared.</h1><p>Join thoughtful communities, trade useful ideas, and learn alongside people who care about the same things.</p></div>
      <div class="room-art" aria-hidden="true"><i></i><i></i><b></b><b></b><b></b><b></b><span>+</span></div></section>
    <div class="room-directory-controls">
      <div class="room-categories" role="group" aria-label="Category"></div>
    </div>
    <section class="room-joined" hidden><h2>Your communities</h2><div></div></section>
    <div class="room-directory-heading"><h2>Communities worth joining</h2><span role="status">Loading communities…</span></div>
    <div class="room-grid"></div>
  </div>`;
  const container = main.querySelector<HTMLElement>('.room-grid')!;
  const result = main.querySelector<HTMLElement>('[role="status"]')!;
  const input = main.querySelector<HTMLInputElement>('input')!;
  const tabs = main.querySelector<HTMLElement>('.room-categories')!;
  const data = await safe(() => api.communities());
  if (!data) { result.textContent = 'Couldn’t load communities. Reload to try again.'; return; }
  const rooms = data.communities;
  const focused = new URLSearchParams(location.search).get('focus');
  if (focused && rooms.some((room) => String(room.id) === focused)) { location.replace(`/communities/${focused}`); return; }
  let category = '';
  function renderDirectory(): void {
    const query = input.value.trim().toLowerCase();
    const visible = rooms.filter((room) => (!category || room.category === category)
      && [room.name, room.description, room.category].some((value) => (value ?? '').toLowerCase().includes(query)));
    result.textContent = visible.length ? `${visible.length} ${visible.length === 1 ? 'community' : 'communities'}` : 'No matching communities';
    container.replaceChildren(...visible.map((room) => {
      const card = document.createElement('article');
      card.className = 'room-card';
      card.style.setProperty('--room-color', communityColors[room.id % communityColors.length]);
      card.innerHTML = `<a href="/communities/${room.id}" class="room-card-cover" aria-label="Open ${esc(room.name)}">${communityMark(room)}</a>
        <div class="room-card-body"><h3><a href="/communities/${room.id}">${esc(room.name)} <span aria-hidden="true">›</span></a></h3>
          <p>${esc(room.description ?? '')}</p><div class="room-card-meta"><span>${room.memberCount.toLocaleString()} members</span>
          ${room.category ? `<span>${esc(room.category)}</span>` : ''}</div></div>`;
      const action = document.createElement(isSignedIn() ? 'button' : 'a');
      action.className = 'room-join';
      action.textContent = isSignedIn() ? actionLabel(room) : 'Sign in to join';
      if (action instanceof HTMLAnchorElement) action.href = '/auth/sign-in';
      else {
        action.type = 'button';
        action.disabled = action.textContent !== 'Request to join';
        action.addEventListener('click', async () => {
          action.disabled = true;
          const response = await safe(() => api.joinCommunity(room.id));
          if (!response) { action.disabled = false; return; }
          room.membership = response.membership.status;
          renderDirectory();
        });
      }
      card.querySelector('.room-card-body')?.append(action);
      return card;
    }));
    const joined = rooms.filter((room) => room.membership === 'member');
    const section = main?.querySelector<HTMLElement>('.room-joined');
    if (section) {
      section.hidden = !joined.length;
      section.querySelector('div')!.innerHTML = joined.map((room) => `<a href="/communities/${room.id}">${esc(room.name)}</a>`).join('');
    }
  }
  for (const name of ['', ...new Set(rooms.flatMap((room) => room.category ? [room.category] : []))]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = name || 'All';
    button.setAttribute('aria-pressed', String(!name));
    button.addEventListener('click', () => {
      category = name;
      tabs.querySelectorAll('button').forEach((tab) => tab.setAttribute('aria-pressed', String(tab === button)));
      renderDirectory();
    });
    tabs.append(button);
  }
  input.addEventListener('input', renderDirectory);
  renderDirectory();
}

// ---------------------------------------------------------------- Library item detail
interface DetailData {
  id: string; title: string; creator: string; platform: string; kind: string;
  status: string; location: string; meta: string; url: string;
  note?: string | null; excerpt?: string | null; transcript?: string | null;
  tags: string[]; failed: boolean; fromApi: boolean;
}

function renderItemDetail(d: DetailData): void {
  document.title = `${d.title} · Madini`;
  setText('#item-title', d.title);
  setText('#item-creator', `${d.creator} on ${d.platform}`);
  setText('#item-meta', d.meta);

  const badges = document.querySelector<HTMLElement>('#item-badges');
  if (badges) {
    const statusClass = d.status === 'Ready' || d.status === 'ready' ? 'bg-primary/12 text-primary'
      : d.status === 'Link only' || d.status === 'link_only' ? 'bg-secondary text-secondary-foreground'
      : 'bg-destructive/10 text-destructive';
    badges.innerHTML = `<span class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-muted-foreground">${esc(d.kind)}</span>
      <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold ${statusClass}">${esc(STATUS_LABEL[d.status] ?? d.status)}</span>
      <span class="inline-flex items-center gap-1 rounded-full bg-muted px-2 py-0.5 text-muted-foreground">${esc(d.location)}</span>`;
  }
  const note = document.querySelector<HTMLElement>('#item-note');
  if (note && d.note) { note.textContent = d.note; note.classList.remove('hidden'); }
  const excerpt = document.querySelector<HTMLElement>('#item-excerpt');
  if (excerpt && d.excerpt) { excerpt.textContent = d.excerpt; excerpt.classList.remove('hidden'); }
  const transcript = document.querySelector<HTMLElement>('#item-transcript');
  if (transcript && d.transcript) { transcript.querySelector('p:last-child')!.textContent = d.transcript; transcript.classList.remove('hidden'); }
  const tags = document.querySelector<HTMLElement>('#item-tags');
  if (tags) tags.innerHTML = d.tags.map((t) => `<span class="rounded-full bg-card px-3 py-1 text-xs font-medium shadow-sm">${esc(t)}</span>`).join('');
  const original = document.querySelector<HTMLAnchorElement>('#item-original');
  if (original) {
    const url = webUrl(d.url);
    if (url) original.href = url;
    else original.hidden = true;
  }

  const retry = document.querySelector<HTMLButtonElement>('#item-retry');
  if (!d.failed) retry?.remove();
  else {
    retry?.classList.remove('hidden');
    retry?.addEventListener('click', async () => {
      if (!d.fromApi) { toast('This is a sample item — retry is available once the backend has this item.', 'err'); return; }
      const res = await safe(() => api.retrySave(d.id));
      if (res) { toast('Retry queued.'); location.reload(); }
    });
  }
  document.querySelector<HTMLButtonElement>('#item-delete')?.addEventListener('click', () => {
    if (!d.fromApi) { toast('This is a sample item and cannot be deleted.', 'err'); return; }
    modal({
      title: 'Delete this item?',
      body: `<p class="text-sm text-muted-foreground">“${esc(d.title)}” will be removed from your library. This cannot be undone.</p>`,
      confirmLabel: 'Delete', danger: true,
      onConfirm: async () => {
        const res = await safe(() => api.deleteSave(d.id));
        if (!res) throw new ApiError(500, 'Could not delete the item.');
        location.href = '/library';
      },
    });
  });
  setText('#item-summary', d.fromApi ? 'Loading…' : 'Sample item — connect the backend for a generated summary.');
}

async function connectLibraryItem(id: string): Promise<void> {
  mark('loading');
  const sample = Object.hasOwn(SAMPLE_ITEMS, id) ? SAMPLE_ITEMS[id] : undefined;
  if (sample) {
    renderItemDetail({
      id, title: sample.title, creator: sample.creator, platform: sample.platform,
      kind: sample.kind, status: sample.status, location: sample.location,
      meta: sample.meta, url: sample.url, note: sample.note, excerpt: sample.excerpt,
      transcript: null, tags: sample.tags, failed: sample.status === 'Failed', fromApi: false,
    });
    mark('demo');
    document.querySelector('#item-delete')?.remove();
    document.querySelector('#item-retry')?.remove();
    document.querySelector('#item-original')?.remove();
    const back = document.querySelector<HTMLAnchorElement>('main a[href="/library"]');
    if (back) { back.href = '/library?sample=1'; back.textContent = 'Back to sample library'; }
    return;
  }

  if (!isSignedIn()) {
    mark('error');
    setText('#item-title', 'Sign in to open your saved item');
    const action = document.querySelector<HTMLAnchorElement>('#item-original');
    if (action) { action.href = '/auth/sign-in'; action.textContent = 'Sign in'; action.removeAttribute('target'); }
    return;
  }
  const response = /^\d+$/.test(id) ? await safe(() => api.save(id)) : null;
  const item = response?.item;
  if (!item) {
    mark('error');
    setText('#item-title', 'Couldn’t open this item');
    document.querySelector('#item-original')?.remove();
    document.querySelector('#item-delete')?.remove();
    return;
  }
  mark('live');
  renderItemDetail({
    id: String(item.id), title: item.title, creator: item.creator ?? 'Unknown',
    platform: item.platform ?? 'Unknown', kind: KIND_LABEL[item.kind] ?? item.kind,
    status: item.status, location: saveLocation(item),
    meta: [fmtDate(item.capturedAt ?? item.savedAt), fmtDuration(item.durationSeconds), item.sizeBytes ? fmtBytes(item.sizeBytes) : ''].filter(Boolean).join(' · '),
    url: item.url, note: item.failureReason ?? item.note, excerpt: item.excerpt ?? item.bodyText,
    transcript: item.transcript, tags: item.tags ?? [],
    failed: ['failed', 'quota', 'link_only'].includes(item.status)
      || (item.kind === 'video' && item.status === 'ready' && !['staged', 'cloud'].includes(item.mediaState ?? '')),
    fromApi: true,
  });

  if (item.status === 'link_only' || item.status === 'ready') setText('#item-retry', 'Capture again');
  const isPending = item.status === 'queued' || item.status === 'fetching';
  const unavailable = item.mediaState === 'delivered'
    || (item.status === 'ready' && !item.mediaState && !item.readerUrl && !item.bodyText);
  if (isPending || unavailable || item.mediaState === 'staged') {
    const message = document.createElement('p');
    message.className = 'madini-library-state';
    message.setAttribute('role', 'status');
    document.querySelector('#item-meta')?.after(message);
    if (unavailable) {
      message.textContent = item.mediaState === 'delivered'
        ? 'A file was delivered previously. Check the device where you downloaded it, or open the original here.'
        : 'The saved file is unavailable here. You can still open the original source.';
    } else if (item.mediaState === 'staged' && !isPending) {
      message.textContent = 'This video is stored temporarily. Download the file if you want to keep a copy.';
    } else {
      const status = document.createElement('span');
      const refresh = document.createElement('button');
      refresh.type = 'button';
      refresh.className = 'madini-field';
      refresh.textContent = 'Check status';
      message.append(status, refresh);
      let inFlight = false;
      let timer: number;
      function updateStatus(current: SaveRecord): void {
        status.textContent = current.status === 'queued'
          ? 'Waiting to start. It’s safe to leave this page and check your Library later.'
          : 'Madini is fetching the source. It’s safe to leave this page and check your Library later.';
      }
      updateStatus(item);
      async function checkStatus(): Promise<void> {
        if (inFlight || !message.isConnected) return;
        inFlight = true;
        refresh.disabled = true;
        try {
          const { item: current } = await api.save(id);
          if (!message.isConnected) return;
          if (current.status === 'queued' || current.status === 'fetching') {
            updateStatus(current);
          } else {
            window.clearInterval(timer);
            location.reload();
          }
        } catch (error) {
          if (error instanceof ApiError && [401, 404].includes(error.status)) window.clearInterval(timer);
          status.textContent = 'Couldn’t check capture status. Use Check status to try again.';
        } finally {
          refresh.disabled = false;
          inFlight = false;
        }
      }
      refresh.addEventListener('click', () => void checkStatus());
      timer = window.setInterval(() => {
        if (!message.isConnected) window.clearInterval(timer);
        else if (!document.hidden) void checkStatus();
      }, 5000);
      window.addEventListener('pagehide', () => window.clearInterval(timer), { once: true });
    }
  }

  const original = document.querySelector<HTMLAnchorElement>('#item-original');
  const excerpt = document.querySelector<HTMLElement>('#item-excerpt');
  const reader = webUrl(item.readerUrl);
  const hasMedia = item.mediaState === 'cloud' || item.mediaState === 'staged';
  if (original && (reader || item.bodyText || hasMedia)) {
    original.classList.remove('bg-primary', 'text-primary-foreground');
    original.classList.add('border-input');
    const action = document.createElement('button');
    action.type = 'button';
    action.className = 'madini-state-action';
    action.textContent = hasMedia ? (['audio', 'video'].includes(item.kind) ? 'Play saved copy' : 'Download saved copy') : 'Read saved copy';
    action.addEventListener('click', async () => {
      if (!hasMedia) {
        if (item.bodyText && excerpt) {
          excerpt.textContent = item.bodyText;
          excerpt.classList.add('madini-reader');
          excerpt.classList.remove('hidden');
          excerpt.tabIndex = -1;
          excerpt.focus();
        } else if (reader) location.href = reader;
        return;
      }
      action.disabled = true;
      let file: Blob;
      try {
        file = await api.savedMedia(item.id);
      } catch (error) {
        const notice = document.createElement('p');
        notice.setAttribute('role', 'alert');
        notice.textContent = error instanceof ApiError && error.status === 410
          ? 'This file is no longer available here. You can still open the original.'
          : 'Couldn’t open the saved file. Try again or open the original.';
        action.parentElement?.parentElement?.querySelector('[data-media-error]')?.remove();
        notice.dataset.mediaError = '';
        action.parentElement?.after(notice);
        return;
      } finally {
        action.disabled = false;
      }
      action.parentElement?.parentElement?.querySelector('[data-media-error]')?.remove();
      const url = URL.createObjectURL(file);
      if (file.type.startsWith('video/') || file.type.startsWith('audio/')) {
        const player = document.createElement(file.type.startsWith('video/') ? 'video' : 'audio');
        player.src = url;
        player.controls = true;
        player.className = 'madini-player';
        player.setAttribute('aria-label', item.title);
        action.closest('div')?.before(player);
        const download = document.createElement('a');
        download.href = url;
        download.download = `${item.title}.${file.type.startsWith('video/') ? 'mp4' : 'mp3'}`;
        download.className = 'madini-field';
        download.textContent = 'Download file';
        action.replaceWith(download);
        void player.play().catch(() => {});
        window.addEventListener('pagehide', () => URL.revokeObjectURL(url), { once: true });
      } else {
        const download = document.createElement('a');
        download.href = url;
        const extension = ({ 'application/msword': 'doc', 'application/vnd.ms-powerpoint': 'ppt', 'application/vnd.ms-excel': 'xls', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'pptx', 'application/vnd.oasis.opendocument.text': 'odt', 'application/vnd.oasis.opendocument.spreadsheet': 'ods', 'application/vnd.oasis.opendocument.presentation': 'odp', 'text/csv': 'csv', 'application/pdf': 'pdf', 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp', 'image/gif': 'gif', 'text/html': 'html' } as Record<string, string>)[file.type.split(';', 1)[0]];
        download.download = extension && !item.title.toLowerCase().endsWith(`.${extension}`) ? `${item.title}.${extension}` : item.title;
        download.click();
        window.setTimeout(() => URL.revokeObjectURL(url), 30000);
      }
    });
    original.before(action);
  }
  if (item.status === 'ready' && original) {
    const share = document.createElement('button');
    share.type = 'button';
    share.className = 'madini-field';
    share.textContent = 'Share with credit';
    share.addEventListener('click', () => modal({
      title: 'Share with credit',
      body: `<p>${esc(item.title)} · ${esc(item.creator ?? item.platform ?? 'Original source')}</p>
        <label for="share-note">Optional note</label><textarea class="madini-field" id="share-note" rows="3" maxlength="2000"></textarea>`,
      confirmLabel: 'Share to Feed',
      onConfirm: async (root) => {
        const note = root.querySelector<HTMLTextAreaElement>('#share-note')?.value.trim();
        await api.publish({ saved_item_id: Number(item.id), note, share_policy: 'credit' });
        toast('Shared to Feed.');
      },
    }));
    original.after(share);
  }

  const details = document.querySelector<HTMLElement>('#item-detail');
  const heading = document.querySelector<HTMLElement>('#item-title')?.parentElement;
  const actions = original?.parentElement;
  if (details && heading && original && actions) {
    details.classList.add('madini-simple-item');
    actions.classList.add('madini-item-actions');
    heading.after(actions);
    const more = disclosure('Item details and actions', 'madini-library-disclosure');
    const content = heading.parentElement;
    content?.append(more);
    const secondaryActions = document.createElement('div');
    secondaryActions.className = 'madini-item-secondary';
    const primary = actions.querySelector('.madini-state-action') ?? (!original.hidden ? original : actions.querySelector('#item-retry'));
    for (const node of Array.from(actions.children)) {
      if (node !== primary) secondaryActions.append(node);
    }
    if (secondaryActions.childElementCount) more.append(secondaryActions);
    for (const node of [document.querySelector('#item-meta'), document.querySelector('#item-tags'), details.querySelector('aside')]) {
      if (node) more.append(node);
    }
    const badges = heading.querySelector('#item-badges');
    if (badges) heading.append(badges);
  }

  void (async () => {
    const sum = await safe(() => api.saveSummary(item!.id));
    setText('#item-summary', sum?.summary ?? (sum && !sum.enabled ? 'Summaries are off for this account.' : 'No summary available yet.'));
  })();
  void api.openSave(item.id).catch(() => {});
  void api.saveUsage().then((usage) => updateUsage(usage.used, usage.limit, usage.deliveredBytes)).catch(() => {});
}

// ---------------------------------------------------------------- Person / profile
const POST_CARD = `<article class="space-y-4 rounded-3xl border bg-card p-5 sm:p-6"><header class="flex items-start gap-3"><span data-slot="avatar" class="grid size-10 shrink-0 place-items-center rounded-full bg-primary/12 text-sm font-semibold text-primary">—</span><div class="min-w-0 flex-1 leading-tight"><a class="block truncate text-sm font-semibold" href="#">—</a><p class="truncate text-xs text-muted-foreground">—</p></div></header><p class="text-[15px] leading-relaxed break-words">—</p><footer class="-mx-2 flex flex-wrap items-center gap-1 border-t pt-3"><button type="button" class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-sm text-muted-foreground hover:bg-muted" aria-pressed="false"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5"></path></svg> 0</button><button type="button" class="inline-flex items-center gap-1 rounded-md px-2.5 py-1 text-sm text-muted-foreground hover:bg-muted">0 comments</button></footer></article>`;

// Feed cards link to sample handles that aren't in the backend's author table.
const SAMPLE_AUTHORS: Record<string, { name: string; bio: string; location: string }> = {
  'amina.reads': { name: 'Amina Odhiambo', bio: 'Biology, slowly and properly. Saving the papers that actually explain things.', location: 'Nairobi, Kenya' },
  'lena.learns': { name: 'Lena Moreau', bio: 'Languages, bread and small daily wins.', location: 'Lyon, France' },
  'mwalimu.juma': { name: 'Mwalimu Juma', bio: 'Engineering notes for first-year students.', location: 'Dar es Salaam' },
  'kofi.looks.up': { name: 'Kofi Mensah', bio: 'Clear skies and the stories behind them.', location: 'Accra, Ghana' },
};

async function connectPerson(handle: string): Promise<void> {
  mark('loading');
  const decoded = decodeURIComponent(handle);
  // Sample handles aren't in the backend — skip those probes entirely so the
  // console stays clean. Real handles still get live author + post lookups.
  const sampleAuthor = SAMPLE_AUTHORS[decoded];
  const [authorRes, postsRes, allPostsRes] = await Promise.all([
    sampleAuthor ? Promise.resolve(null) : (async () => { try { return await api.author(decoded); } catch { return null; } })(),
    sampleAuthor ? Promise.resolve(null) : (async () => { try { return await api.authorPosts(decoded); } catch { return null; } })(),
    safe(() => api.posts()),
  ]);
  const author: Author = authorRes ?? {
    handle: decoded,
    name: sampleAuthor?.name ?? decoded.replace(/[._-]/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
    bio: sampleAuthor?.bio ?? null,
    stats: null, verified: false, avatar: null, cover: null,
    location: sampleAuthor?.location ?? null, followers: 0, following: false,
  };
  const posts: Post[] = postsRes
    ?? (sampleAuthor ? (allPostsRes ?? []).slice(0, 6) : (allPostsRes ?? []).filter((p) => p.handle === decoded));
  mark(authorRes && postsRes ? 'live' : 'demo');
  document.title = `${author.name} · Madini`;

  const initials = author.name.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase();
  setText('#profile-avatar', initials);
  setText('#profile-name', author.name);
  setText('#profile-handle', `@${author.handle}${author.location ? ` · ${author.location}` : ''}`);
  setText('#profile-bio', author.bio ?? author.stats ?? '');
  setText('#profile-followers', `${author.followers.toLocaleString()} followers`);

  const followBtn = document.querySelector<HTMLButtonElement>('#profile-follow');
  if (followBtn) {
    let following = !!author.following;
    followBtn.textContent = following ? 'Following' : 'Follow';
    followBtn.addEventListener('click', async () => {
      if (!authorRes) { toast('This is a sample profile — following works on live authors.', 'err'); return; }
      const res = await safe(() => following ? api.unfollow(decoded) : api.follow(decoded));
      if (res) { following = res.following; followBtn.textContent = following ? 'Following' : 'Follow'; setText('#profile-followers', `${res.followers.toLocaleString()} followers`); }
    });
  }

  const list = document.querySelector<HTMLElement>('#profile-posts');
  if (list) {
    const container = document.createElement('div');
    container.innerHTML = POST_CARD;
    const tmpl = container.firstElementChild as HTMLElement;
    const all = posts;
    const built = all.slice(0, PAGE_SIZE).map((p) => {
      const c = tmpl.cloneNode(true) as HTMLElement;
      const h = c.querySelector('header')!;
      setLabel(h.querySelector('[data-slot=avatar]') ?? null, initials);
      const a = h.querySelector<HTMLAnchorElement>('a');
      if (a) { a.textContent = author.name; a.href = `/people/${author.handle}`; }
      const hp = h.querySelector('p');
      if (hp) hp.textContent = `@${p.handle} · ${fmtDate(p.date)}`;
      const body = c.querySelector('p.leading-relaxed');
      if (body) body.textContent = p.body;
      const btns = c.querySelectorAll('footer button');
      setLabel(btns[0] ?? null, String(p.likes));
      if (btns[1]) btns[1].textContent = `${p.comments} comments`;
      c.dataset.postId = p.id;
      c.dataset.liked = String(!!p.liked);
      return c;
    });
    if (built.length) list.replaceChildren(...built);
    else list.innerHTML = '<p class="text-sm text-muted-foreground">No posts yet.</p>';

    list.querySelectorAll<HTMLElement>('article[data-post-id]').forEach((card) => {
      const id = card.dataset.postId!;
      const like = card.querySelector<HTMLButtonElement>('footer button[aria-pressed]');
      like?.addEventListener('click', async () => {
        const liked = card.dataset.liked === 'true';
        const res = await safe(() => liked ? api.unlike(id) : api.like(id));
        if (res) { card.dataset.liked = String(res.liked); setLabel(like, String(res.likes)); like.setAttribute('aria-pressed', String(res.liked)); }
      });
    });

    const more = document.querySelector<HTMLElement>('#profile-more');
    if (more && all.length > PAGE_SIZE) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'w-full rounded-xl border bg-card p-3 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground';
      b.textContent = `Load more (${all.length - PAGE_SIZE} remaining)`;
      b.addEventListener('click', () => { /* one extra page */ const rest = all.slice(PAGE_SIZE).map((p) => {
        const c = tmpl.cloneNode(true) as HTMLElement;
        const h = c.querySelector('header')!;
        setLabel(h.querySelector('[data-slot=avatar]') ?? null, initials);
        const a = h.querySelector<HTMLAnchorElement>('a'); if (a) { a.textContent = author.name; a.href = `/people/${author.handle}`; }
        const hp = h.querySelector('p'); if (hp) hp.textContent = `@${p.handle} · ${fmtDate(p.date)}`;
        const body = c.querySelector('p.leading-relaxed'); if (body) body.textContent = p.body;
        const btns = c.querySelectorAll('footer button'); setLabel(btns[0] ?? null, String(p.likes)); if (btns[1]) btns[1].textContent = `${p.comments} comments`;
        return c;
      }); list!.append(...rest); b.remove(); });
      more.appendChild(b);
    }
  }
}

// ---------------------------------------------------------------- Auth
function finishSignIn(token: string, user: { id: number | string; name: string; email: string }, status: HTMLElement, label: string): void {
  setSession(token, user);
  status.textContent = label;
  toast(label);
  window.setTimeout(() => { location.href = afterSignIn(); }, 700);
}

function connectAuth(): void {
  const emailBtn = findByText('button', 'Continue with email');
  const surface = document.querySelector<HTMLElement>('[data-slot="auth-surface"]');
  if (!emailBtn || !surface) return;

  // Offer only providers the server has configured.
  void (async () => {
    const providers = await api.oauthProviders().catch(() => null);
    document.querySelectorAll<HTMLButtonElement>('button').forEach((button) => {
      const match = button.textContent?.trim().match(/Continue with (Google|Apple|Microsoft)/);
      if (!match) return;
      const provider = match[1].toLowerCase() as 'google' | 'apple' | 'microsoft';
      if (!providers?.providers[provider]) {
        button.remove();
        return;
      }
      enable(button);
      button.addEventListener('click', () => { location.href = api.oauthStartUrl(provider); });
    });
  })();

  emailBtn.addEventListener('click', () => {
    if (document.getElementById('madini-auth-form')) return;
    const form = document.createElement('form');
    form.id = 'madini-auth-form';
    form.className = 'space-y-3 border-t pt-4';
    form.innerHTML = `
      <div class="flex gap-1 rounded-lg bg-muted p-1 text-xs">
        <button type="button" data-tab="login" class="flex-1 rounded-md bg-background px-2 py-1.5 font-medium shadow-sm">Sign in</button>
        <button type="button" data-tab="register" class="flex-1 rounded-md px-2 py-1.5 text-muted-foreground">Create account</button>
        <button type="button" data-tab="code" class="flex-1 rounded-md px-2 py-1.5 text-muted-foreground">Email code</button>
      </div>
      <div data-register-fields class="hidden"><label for="auth-name">Name</label><input id="auth-name" name="name" type="text" autocomplete="name" placeholder="Your name" class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" /></div>
      <label for="auth-email">Email</label><input id="auth-email" name="email" type="email" required autocomplete="email" placeholder="Email" class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" />
      <div data-password-fields>
        <label for="auth-password">Password</label><input id="auth-password" name="password" type="password" required minlength="8" autocomplete="current-password" placeholder="Password (min 8 characters)" class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" />
        <div data-register-fields class="hidden pt-2"><label for="auth-confirm">Confirm password</label><input id="auth-confirm" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" placeholder="Confirm password" class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" /></div>
      </div>
      <div data-code-fields class="hidden space-y-2">
        <button type="button" data-send-code class="h-9 w-full rounded-md border border-input text-sm font-medium hover:bg-muted">Send sign-in code</button>
        <label for="auth-code">Email code</label><input id="auth-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6-digit code" class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" />
      </div>
      <p data-field-error role="alert" class="hidden text-xs text-destructive"></p>
      <button type="submit" data-submit class="h-9 w-full rounded-md bg-primary text-sm font-medium text-primary-foreground">Sign in</button>
      <p data-status role="status" class="text-center text-xs text-muted-foreground"></p>`;
    surface.appendChild(form);

    const fieldErr = form.querySelector<HTMLElement>('[data-field-error]')!;
    const status = form.querySelector<HTMLElement>('[data-status]')!;
    const submit = form.querySelector<HTMLButtonElement>('[data-submit]')!;
    const codeFields = form.querySelector<HTMLElement>('[data-code-fields]')!;
    const passwordFields = form.querySelector<HTMLElement>('[data-password-fields]')!;
    const sendCode = form.querySelector<HTMLButtonElement>('[data-send-code]')!;
    const codeInput = form.querySelector<HTMLInputElement>('input[name=code]')!;
    let mode: 'login' | 'register' | 'code' = 'login';

    const setMode = (m: 'login' | 'register' | 'code') => {
      mode = m;
      form.querySelectorAll<HTMLElement>('[data-register-fields]').forEach((el) => el.classList.toggle('hidden', m !== 'register'));
      passwordFields.classList.toggle('hidden', m === 'code');
      codeFields.classList.toggle('hidden', m !== 'code');
      const nameInput = form.querySelector<HTMLInputElement>('input[name=name]');
      const confirm = form.querySelector<HTMLInputElement>('input[name=password_confirmation]');
      const password = form.querySelector<HTMLInputElement>('input[name=password]');
      if (nameInput) nameInput.required = m === 'register';
      if (confirm) confirm.required = m === 'register';
      if (password) password.required = m !== 'code';
      codeInput.required = m === 'code';
      form.querySelectorAll<HTMLButtonElement>('[data-tab]').forEach((t) => {
        const on = t.dataset.tab === m;
        t.setAttribute('aria-pressed', String(on));
        t.className = `flex-1 rounded-md px-2 py-1.5 ${on ? 'bg-background font-medium shadow-sm' : 'text-muted-foreground'}`;
      });
      submit.textContent = m === 'code' ? 'Verify code' : m === 'register' ? 'Create account' : 'Sign in';
      fieldErr.classList.add('hidden');
      status.textContent = '';
    };
    setMode('login');
    form.querySelector<HTMLInputElement>('#auth-email')?.focus();
    form.querySelectorAll<HTMLButtonElement>('[data-tab]').forEach((t) => t.addEventListener('click', () => setMode(t.dataset.tab as 'login' | 'register' | 'code')));

    sendCode.addEventListener('click', async () => {
      const email = form.querySelector<HTMLInputElement>('input[name=email]')!.value.trim();
      if (!email) { fieldErr.textContent = 'Enter your email first.'; fieldErr.classList.remove('hidden'); return; }
      const res = await safe(() => api.requestEmailCode(email));
      if (!res) { status.textContent = 'Could not send the code.'; return; }
      status.textContent = res.devCode
        ? `Code sent (local dev: ${res.devCode}). It expires in ${res.expiresInMinutes} minutes.`
        : `Code sent to ${email}. It expires in ${res.expiresInMinutes} minutes.`;
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      fieldErr.classList.add('hidden');
      const email = form.querySelector<HTMLInputElement>('input[name=email]')!.value.trim();

      if (mode === 'code') {
        const code = codeInput.value.trim();
        if (code.length !== 6) { fieldErr.textContent = 'Enter the 6-digit code.'; fieldErr.classList.remove('hidden'); return; }
        const res = await safe(() => api.verifyEmailCode(email, code));
        if (!res) { status.textContent = 'That code did not work.'; return; }
        finishSignIn(res.token, res.user, status, `Signed in as ${res.user.name}.`);
        return;
      }

      const password = form.querySelector<HTMLInputElement>('input[name=password]')!.value;
      if (mode === 'register') {
        const name = form.querySelector<HTMLInputElement>('input[name=name]')!.value.trim();
        const confirmation = form.querySelector<HTMLInputElement>('input[name=password_confirmation]')!.value;
        if (!name) { fieldErr.textContent = 'Enter your name.'; fieldErr.classList.remove('hidden'); return; }
        if (password !== confirmation) { fieldErr.textContent = 'Passwords do not match.'; fieldErr.classList.remove('hidden'); return; }
        const res = await safe(() => api.register(name, email, password));
        if (!res) { status.textContent = 'Could not create the account.'; return; }
        finishSignIn(res.token, res.user, status, `Account created for ${res.user.name}.`);
      } else {
        const res = await safe(() => api.login(email, password));
        if (!res) { status.textContent = 'Sign in failed — check your credentials.'; return; }
        finishSignIn(res.token, res.user, status, `Signed in as ${res.user.name}.`);
      }
    });
  });
}

/** OAuth lands here with ?token=…; store the session and continue. */
function connectAuthCallback(): void {
  const token = new URLSearchParams(location.search).get('token');
  const status = document.querySelector<HTMLElement>('#callback-status');
  const error = document.querySelector<HTMLElement>('#callback-error');
  if (!token) {
    if (status) status.textContent = 'No sign-in token was returned.';
    error?.classList.remove('hidden');
    if (error) error.textContent = 'Please start sign-in again from the sign-in page.';
    return;
  }
  try { localStorage.setItem('sauti-token', token); } catch { /* ignore */ }
  void (async () => {
    const me = await safe(() => api.me());
    if (me) {
      try { localStorage.setItem('sauti-user', JSON.stringify(me.user)); } catch { /* ignore */ }
      if (status) status.textContent = `Signed in as ${me.user.name}. Taking you to your library…`;
      window.setTimeout(() => { location.href = afterSignIn(); }, 800);
    } else {
      error?.classList.remove('hidden');
      if (error) error.textContent = 'We could not confirm that sign-in. Please try again.';
    }
  })();
}

// ---------------------------------------------------------------- Shelf detail
interface ShelfLessonDetail {
  id: number; position: number; instruction: string | null;
  item: { id: number; title: string; url: string; creator: string | null; durationSeconds: number | null } | null;
  progress: string; note: string | null;
}

async function connectShelfDetail(id: string): Promise<void> {
  mark('loading');
  const numericId = Number(id);
  const res = await safe(() => api.learningPath(numericId));
  const path = res?.path as (LearningPath & {
    owner?: string; isOwner?: boolean; enrolled?: boolean;
    lessons?: ShelfLessonDetail[];
  }) | undefined;
  if (!path) { mark('demo'); setText('#shelf-title', 'Shelf not found'); return; }
  mark('live');
  document.title = `${path.title} | Madini`;

  const lessons = (path.lessons ?? []).slice().sort((a, b) => a.position - b.position);
  const completed = lessons.filter((l) => l.progress === 'completed').length;
  const percent = lessons.length ? Math.round((completed / lessons.length) * 100) : 0;
  const totalMinutes = lessons.reduce((n, l) => n + Math.round((l.item?.durationSeconds ?? 0) / 60), 0);

  setText('#shelf-title', path.title);
  setText('#shelf-desc', path.description ?? '');
  setText('#shelf-stats', `${lessons.length} lessons · ${totalMinutes} min total · Updated ${fmtDate(path.createdAt)}`);
  setText('#shelf-progress-label', `${completed} / ${lessons.length} complete`);
  setText('#shelf-percent', `${percent}%`);
  const bar = document.querySelector<HTMLElement>('#shelf-progress-bar');
  if (bar) bar.style.width = `${percent}%`;
  const badges = document.querySelector<HTMLElement>('#shelf-badges');
  if (badges) badges.innerHTML = `<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ${path.visibility === 'public' ? 'bg-primary/12 text-primary' : 'bg-secondary text-secondary-foreground'}">${path.visibility === 'public' ? 'Public' : path.visibility === 'community' ? 'Community' : 'Private'}</span><span class="inline-flex items-center rounded-full bg-muted px-2 py-0.5 text-muted-foreground">${esc(path.subject ?? 'General')}</span>`;
  setText('#shelf-curator', path.owner ?? 'Madini Library');
  setText('#shelf-curator-note', lessons[0]?.instruction ?? 'Work through each lesson, then take a note.');

  function lessonUrl(lesson: ShelfLessonDetail): string | null {
    if (!lesson.item) return null;
    return path?.isOwner ? `/library/${lesson.item.id}` : webUrl(lesson.item.url);
  }
  const list = document.querySelector<HTMLElement>('#shelf-lessons');
  if (list) {
    if (lessons.length === 0) { list.innerHTML = '<p class="text-sm text-muted-foreground">No lessons yet.</p>'; }
    else {
      const upNext = lessons.find((l) => l.progress !== 'completed');
      list.innerHTML = lessons.map((l) => `
        <div class="rounded-xl border bg-card p-4" data-lesson="${l.id}">
          <div class="flex items-start gap-3"><span class="font-mono text-xs text-muted-foreground">${l.position}.</span>
            <div class="min-w-0 flex-1"><p class="font-medium">${lessonUrl(l) ? `<a class="underline" href="${esc(lessonUrl(l))}">${esc(l.item?.title)}</a>` : esc(l.item?.title ?? 'Untitled lesson')}</p>
              <p class="pt-1 text-xs text-muted-foreground">${esc(l.item?.creator ?? '')}${l.item?.durationSeconds ? ` · ${Math.round(l.item.durationSeconds / 60)} min` : ''}</p>
              ${l.instruction ? `<p class="pt-2 text-xs text-muted-foreground">${esc(l.instruction)}</p>` : ''}</div>
            ${upNext?.id === l.id ? '<span class="rounded-full bg-primary/12 px-2 py-0.5 text-[11px] font-semibold text-primary">Up next</span>' : ''}
          </div>
          <div class="flex flex-wrap justify-end gap-2 pt-3">${path.isOwner ? `<button class="madini-field" data-move="${l.id}" data-position="${l.position - 1}" ${l === lessons[0] ? 'disabled' : ''}>Move up</button>
          <button class="madini-field" data-move="${l.id}" data-position="${l.position + 1}" ${l === lessons.at(-1) ? 'disabled' : ''}>Move down</button>` : ''}<button type="button" data-toggle="${l.id}" class="h-8 rounded-md bg-secondary px-2.5 text-xs font-medium text-secondary-foreground hover:bg-secondary/80">${l.progress === 'completed' ? 'Mark as not done' : 'Mark as done'}</button></div>
        </div>`).join('');
      list.querySelectorAll<HTMLButtonElement>('[data-move]').forEach((button) => button.addEventListener('click', async () => {
        const controls = list.querySelectorAll<HTMLButtonElement>('[data-move]:not(:disabled)');
        controls.forEach((control) => { control.disabled = true; });
        const result = await safe(() => api.moveLesson(numericId, Number(button.dataset.move), Number(button.dataset.position)));
        if (result) location.reload();
        else controls.forEach((control) => { control.disabled = false; });
      }));
      list.querySelectorAll<HTMLButtonElement>('button[data-toggle]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const lesson = lessons.find((l) => String(l.id) === btn.dataset.toggle);
          if (!lesson) return;
          const status = lesson.progress === 'completed' ? 'not_started' : 'completed';
          btn.disabled = true;
          const r = await safe(async () => {
            if (!path.enrolled) { await api.enrollPath(numericId); path.enrolled = true; }
            return api.lessonProgress(numericId, lesson.id, status);
          });
          btn.disabled = false;
          if (r) { lesson.progress = status; toast(status === 'completed' ? 'Lesson done.' : 'Lesson reopened.'); location.reload(); }
        });
      });
    }
  }

  const next = lessons.find((lesson) => lesson.progress !== 'completed' && lessonUrl(lesson));
  const cont = document.querySelector<HTMLAnchorElement>('#shelf-continue');
  if (cont && next) { cont.href = lessonUrl(next)!; cont.textContent = 'Continue learning'; }
  else cont?.remove();

  if (path.isOwner && list) {
    const add = document.createElement('button');
    add.type = 'button';
    add.className = 'madini-state-action';
    add.textContent = 'Add lesson';
    add.addEventListener('click', async () => {
      const result = await safe(() => api.saves());
      if (!result) return;
      if (!result.items.length) { toast('Save a resource in Library first.'); return; }
      modal({
        title: 'Add lesson',
        body: `<label for="shelf-saved-item">Saved resource</label>
          <select class="madini-field" id="shelf-saved-item">${result.items.map((item) => `<option value="${esc(item.id)}">${esc(item.title)}</option>`).join('')}</select>`,
        confirmLabel: 'Add lesson',
        onConfirm: async (root) => {
          const selected = root.querySelector<HTMLSelectElement>('#shelf-saved-item')!.value;
          await api.addLesson(numericId, selected);
          location.reload();
        },
      });
    });
    list.before(add);
  }

  // Edit (owner) and Share (publish) — real actions, not placeholder buttons.
  document.querySelector<HTMLButtonElement>('#shelf-edit')?.addEventListener('click', () => {
    if (!path.isOwner) { toast('Only the curator can edit this shelf.', 'err'); return; }
    modal({
      title: 'Edit shelf',
      body: `<label class="block text-sm font-medium">Title</label><input name="title" value="${esc(path.title)}" class="mt-2 h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm" />
             <label class="block pt-3 text-sm font-medium">Description</label><textarea name="description" rows="3" class="mt-2 w-full rounded-md border border-input bg-transparent p-3 text-sm">${esc(path.description ?? '')}</textarea>`,
      confirmLabel: 'Save',
      onConfirm: async (root) => {
        const title = root.querySelector<HTMLInputElement>('input[name=title]')!.value.trim();
        const description = root.querySelector<HTMLTextAreaElement>('textarea[name=description]')!.value.trim();
        const r = await safe(() => api.updateLearningPath(numericId, { title, description }));
        if (!r) throw new ApiError(500, 'Could not save changes.');
        toast('Shelf updated.'); location.reload();
      },
    });
  });
  const shareShelf = document.querySelector<HTMLButtonElement>('#shelf-share');
  if (!path.isOwner) {
    shareShelf?.remove();
    document.querySelector('#shelf-edit')?.remove();
  } else {
    shareShelf?.addEventListener('click', async () => {
      const result = await safe(() => api.myCommunities());
      modal({
        title: 'Share shelf',
        body: `<label for="shelf-audience">Who can open this shelf?</label>
          <select class="madini-field" id="shelf-audience">
            <option value="private">Only me</option><option value="public">Public</option>
            ${(result?.communities ?? []).map((community) => `<option value="${community.id}">${esc(community.name)} members</option>`).join('')}
          </select>`,
        confirmLabel: 'Save visibility',
        extra: (root) => {
          const audience = root.querySelector<HTMLSelectElement>('#shelf-audience')!;
          audience.value = path.visibility === 'community' ? String(path.communityId) : path.visibility;
        },
        onConfirm: async (root) => {
          const audience = root.querySelector<HTMLSelectElement>('#shelf-audience')!.value;
          if (!audience) throw new Error('Choose an audience.');
          if (audience === 'public' || audience === 'private') await api.publishPath(numericId, audience);
          else await api.publishPath(numericId, 'community', Number(audience));
          location.reload();
        },
      });
    });
  }

  const noteEl = document.querySelector<HTMLTextAreaElement>('#shelf-note');
  const noteStatus = document.querySelector<HTMLElement>('#shelf-note-status');
  const saveNote = document.querySelector<HTMLButtonElement>('#shelf-note-save');
  noteStatus?.setAttribute('role', 'status');
  if (!noteEl || !saveNote) return;
  if (!lessons.length) {
    noteEl.disabled = true;
    saveNote.disabled = true;
    if (noteStatus) noteStatus.textContent = 'Add a lesson to keep notes.';
    return;
  }
  let activeLesson = next ?? lessons[0];
  const draft = new Map<number, string>();
  const select = document.createElement('select');
  select.className = 'madini-field';
  select.setAttribute('aria-label', 'Lesson for private notes');
  lessons.forEach((lesson) => select.append(new Option(lesson.item?.title ?? `Lesson ${lesson.position}`, String(lesson.id))));
  select.value = String(activeLesson.id);
  noteEl.setAttribute('aria-label', 'Private lesson note');
  noteEl.value = activeLesson.note ?? '';
  noteEl.before(select);
  select.addEventListener('change', () => {
    draft.set(activeLesson.id, noteEl.value);
    activeLesson = lessons.find((lesson) => String(lesson.id) === select.value) ?? activeLesson;
    noteEl.value = draft.get(activeLesson.id) ?? activeLesson.note ?? '';
    if (noteStatus) noteStatus.textContent = '';
  });
  saveNote.addEventListener('click', async () => {
    const body = noteEl.value.trim();
    if (!body) { if (noteStatus) noteStatus.textContent = 'Write a note first.'; return; }
    const lesson = activeLesson;
    saveNote.disabled = true;
    const saved = await safe(() => api.saveLessonNote(numericId, lesson.id, body));
    saveNote.disabled = false;
    if (!saved) return;
    lesson.note = saved.note;
    if (activeLesson === lesson && noteStatus) noteStatus.textContent = 'Private note saved.';
  });
}

// ---------------------------------------------------------------- Community detail
async function connectCommunityDetail(id: string): Promise<void> {
  const main = document.querySelector('main');
  if (!main) return;
  main.innerHTML = `<div class="room-page room-profile-page">
    <a class="room-back" href="/communities">← All communities</a>
    <section class="room-profile">
      <div class="room-profile-cover" aria-hidden="true"><span>Learn · Share · Grow</span></div>
      <div class="room-profile-body"><span class="room-mark" id="community-avatar" aria-hidden="true"></span>
        <div><p id="community-category"></p><h1 id="community-name">Loading community…</h1><p id="community-desc"></p><p id="community-stats"></p></div>
        <div class="room-profile-actions"><button id="community-newpost" class="room-composer" type="button" hidden>＋ Create post</button><button class="room-join" id="community-action" type="button" hidden></button></div>
      </div>
      <div class="room-profile-tabs" role="group" aria-label="Community content"><button id="tab-posts" type="button" aria-pressed="true">Posts</button>
        <button id="tab-about" type="button" aria-pressed="false">About</button>
        <button id="tab-shelves" type="button" aria-pressed="false">Resources</button>
        <button id="tab-members" type="button" aria-pressed="false">Members</button></div>
    </section>
    <div class="room-discussion-grid"><div>
      <section id="community-posts" class="room-posts" aria-label="Community posts"></section></div>
      <aside class="room-members"><h2>Members</h2><ul id="community-members"></ul></aside>
    </div></div>`;
  mark('loading');
  const numericId = Number(id);
  const list = await safe(() => api.communities());
  const cm = list?.communities.find((community) => community.id === numericId);
  if (!cm) { mark('demo'); setText('#community-name', 'Community not found'); return; }
  mark('live');
  document.title = `${cm.name} | Madini`;
  main.style.setProperty('--room-color', communityColors[cm.id % communityColors.length]);
  const composer = main.querySelector<HTMLButtonElement>('#community-newpost');
  if (composer) composer.hidden = cm.membership !== 'member';

  const initials = cm.name.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase();
  setText('#community-avatar', initials);
  setText('#community-category', `${cm.category ?? 'Community'} · ${cm.visibility === 'invite_only' ? 'Invite only' : 'Approval'}`);
  setText('#community-name', cm.name);
  setText('#community-desc', cm.description ?? '');
  setText('#community-stats', `${cm.memberCount.toLocaleString()} members · ${cm.postCount || 0} posts`);

  const action = document.querySelector<HTMLButtonElement>('#community-action');
  if (action) {
    action.hidden = false;
    const label = actionLabel(cm);
    if (!isSignedIn()) {
      action.textContent = 'Sign in to join';
      enable(action);
      action.addEventListener('click', () => { location.href = '/auth/sign-in'; });
    } else {
    action.textContent = label;
    if (label === 'Request to join') {
      enable(action);
      action.addEventListener('click', async () => {
        const r = await safe(() => api.joinCommunity(cm.id));
        if (r) { cm.membership = r.membership.status; action.disabled = true; action.textContent = r.membership.status === 'member' ? 'Member' : 'Requested'; toast(r.membership.status === 'member' ? 'Joined.' : 'Request sent — an admin must approve.'); }
      });
    } else action.setAttribute('disabled', '');
    }
  }

  // Active members.
  const membersBox = document.querySelector<HTMLElement>('#community-members');
  if (membersBox) {
    const m = await safe(() => api.communityMembers(cm.id));
    const names = m?.members ?? [];
    membersBox.innerHTML = names.length
      ? names.map((x) => `<li class="flex items-center gap-2"><span class="grid size-6 place-items-center rounded-full bg-primary/12 text-[10px] font-semibold text-primary">${esc(x.name.split(/\s+/).map((w) => w[0]).join('').slice(0, 2).toUpperCase())}</span>${esc(x.name)}</li>`).join('')
      : '<li class="text-muted-foreground">No members yet.</li>';
  }

  const postsBox = document.querySelector<HTMLElement>('#community-posts');
  const joinPrompt = '<p class="text-sm text-muted-foreground">Join this community to see and post on its shelf.</p>';
  let communityView: 'posts' | 'shelves' | 'about' | 'members' = 'posts';
  const renderPosts = async () => {
    if (!postsBox) return;
    // Posts are member-gated; don't fire a doomed 403 for non-members.
    if (cm.membership !== 'member') { postsBox.innerHTML = joinPrompt; return; }
    const r = await (async () => { try { return await api.communityPosts(cm.id); } catch { return null; } })();
    if (communityView !== 'posts') return;
    if (!r) { postsBox.textContent = 'Couldn’t load posts. Select Posts to retry.'; return; }
    const posts = (r.posts ?? []) as CommunityPost[];
    if (!posts.length) {
      postsBox.textContent = 'No posts yet. Be the first to share something.';
      return;
    }
    postsBox.replaceChildren(...posts.map((post) => {
      const card = post.credit ? creditedResourceCard(post.credit, post.author, post.body) : document.createElement('article');
      if (!post.credit) {
        card.className = 'room-post';
        card.innerHTML = `<p class="text-xs text-muted-foreground">${esc(post.author ?? 'Member')} · ${esc(fmtDate(post.createdAt))}</p>
          <p class="pt-2 text-sm">${esc(post.body)}</p>`;
      }
      const comments = disclosure(`${post.comments?.length ?? 0} replies`, 'room-replies');
      for (const comment of post.comments ?? []) {
        const reply = document.createElement('p');
        reply.innerHTML = `<strong>${esc(comment.author ?? 'Member')}</strong> ${esc(comment.body)}`;
        comments.append(reply);
      }
      if (cm.membership === 'member') {
        const form = document.createElement('form');
        form.innerHTML = '<textarea required maxlength="1000" rows="2" aria-label="Write a reply" placeholder="Write a reply"></textarea><button type="submit" class="room-join">Reply</button>';
        form.addEventListener('submit', async (event) => {
          event.preventDefault();
          const field = form.querySelector('textarea')!;
          const submit = form.querySelector('button')!;
          const body = field.value.trim();
          if (!body || submit.disabled) return;
          submit.disabled = true;
          const reply = await safe(() => api.replyToCommunityPost(cm.id, post.id, body));
          submit.disabled = false;
          if (!reply) return;
          post.comments ??= [];
          post.comments.push({ ...reply.comment, createdAt: new Date().toISOString() });
          const line = document.createElement('p');
          line.innerHTML = `<strong>${esc(reply.comment.author)}</strong> ${esc(reply.comment.body)}`;
          form.before(line);
          comments.querySelector('summary')!.textContent = `${post.comments.length} ${post.comments.length === 1 ? 'reply' : 'replies'}`;
          field.value = '';
        });
        comments.append(form);
      }
      card.append(comments);
      return card;
    }));
  };
  void renderPosts();

  // Posts / Shelves tabs.
  const tabPosts = document.querySelector<HTMLButtonElement>('#tab-posts');
  const tabShelves = document.querySelector<HTMLButtonElement>('#tab-shelves');
  const setTab = async (which: typeof communityView) => {
    communityView = which;
    for (const tab of main.querySelectorAll('.room-profile-tabs button')) {
      tab.setAttribute('aria-pressed', String(tab.id === `tab-${which}`));
    }
    if (which === 'about' && postsBox) {
      postsBox.innerHTML = `<section class="room-post"><h2>About ${esc(cm.name)}</h2><p>${esc(cm.description || 'No description yet.')}</p></section>`;
      return;
    }
    if (which === 'members' && postsBox) {
      const list = membersBox?.cloneNode(true) as HTMLElement | undefined;
      if (list) list.removeAttribute('id');
      const section = document.createElement('section');
      section.className = 'room-members';
      section.innerHTML = '<h2>Members</h2>';
      if (list) section.append(list);
      postsBox.replaceChildren(section);
      return;
    }
    if (which === 'posts') void renderPosts();
    else if (postsBox) {
      if (cm.membership !== 'member') { postsBox.innerHTML = joinPrompt; return; }
      postsBox.textContent = 'Loading shelves…';
      const result = await safe(() => api.communityShelves(cm.id));
      if (communityView !== 'shelves') return;
      if (!result?.shelves.length) {
        postsBox.textContent = result ? 'No shelves have been shared here yet.' : 'Couldn’t load shelves. Select Shelves to retry.';
        return;
      }
      postsBox.innerHTML = result.shelves.map((shelf) => `<article class="madini-credit-card rounded-xl border bg-card p-5">
        <h3><a href="/shelves/${shelf.id}">${esc(shelf.title)}</a></h3>
        <p>${esc(shelf.owner ?? 'Madini member')} · ${shelf.lessonCount} lessons</p>
        </article>`).join('');
    }
  };
  tabPosts?.addEventListener('click', () => setTab('posts'));
  tabShelves?.addEventListener('click', () => setTab('shelves'));
  main.querySelector('#tab-about')?.addEventListener('click', () => void setTab('about'));
  main.querySelector('#tab-members')?.addEventListener('click', () => void setTab('members'));

  // New post.
  document.querySelector<HTMLButtonElement>('#community-newpost')?.addEventListener('click', () => {
    modal({
      title: 'New post',
      body: `<label class="block text-sm font-medium">What did you learn?</label><textarea name="body" rows="4" maxlength="2000" class="mt-2 w-full rounded-md border border-input bg-transparent p-3 text-sm" placeholder="Share a resource, idea, or question…"></textarea>`,
      confirmLabel: 'Post',
      onConfirm: async (root) => {
        const body = root.querySelector<HTMLTextAreaElement>('textarea[name=body]')?.value.trim();
        if (!body) throw new ApiError(422, 'Write something first.');
        const r = await safe(() => api.createCommunityPost(cm.id, body));
        if (!r) throw new ApiError(500, 'Could not post. Join the community first.');
        toast('Posted.'); void renderPosts();
      },
    });
  });
}

// ---------------------------------------------------------------- Dispatch
export function connect(path: string): void {
  wireAccount();
  if (path === '/library') void connectLibrary();
  else if (path === '/capture') void connectCapture();
  else if (path === '/explore') connectExplore();
  else if (path === '/feed') void connectFeed();
  else if (path === '/shelves') void connectShelves();
  else if (path === '/communities') void connectCommunities();
  else if (path === '/auth/sign-in') connectAuth();
  else if (path === '/auth/callback') connectAuthCallback();
  else if (/^\/library\/[^/]+$/.test(path)) void connectLibraryItem(path.split('/')[2]);
  else if (/^\/people\/[^/]+$/.test(path)) void connectPerson(path.split('/')[2]);
  else if (/^\/shelves\/[^/]+$/.test(path)) void connectShelfDetail(path.split('/')[2]);
  else if (/^\/communities\/[^/]+$/.test(path)) void connectCommunityDetail(path.split('/')[2]);
  else void safe(() => api.health()).then((r) => mark(r ? 'live' : 'error'));
}
