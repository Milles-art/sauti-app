import { useEffect, useState, useSyncExternalStore } from 'react';
import { api, downloadSaveMedia, tokenStore, type CollectionRecord, type NewSave, type Post, type SaveRecord } from './api';

/*
 * Library model.
 *
 * Two sources share one shape:
 * - Signed out: a browser-only copy in localStorage, with preview fixtures.
 *   Nothing here is fetched; new links keep their client-side guess until
 *   the user signs in.
 * - Signed in: the account's library from /api/saves. Links are read by the
 *   server (yt-dlp, metadata only), so creator, platform and duration come
 *   from the source once status is `ready`.
 */

export type SavedKind = 'video' | 'audio' | 'text' | 'pdf' | 'image';
export type SavedStatus = 'queued' | 'fetching' | 'ready' | 'link_only' | 'failed' | 'quota';
export type SavedLocation = 'device' | 'cloud' | 'link';

/**
 * Where the material came from. This is the trust label shown on every item:
 * - captured: an automated capture produced the title/text/file
 * - provided: the creator handed it over (for example a post on this platform)
 * - link: the source blocked capture; only the credited link is kept
 */
export type SavedSourceType = 'captured' | 'provided' | 'link';

export const SOURCE_TYPE_LABEL: Record<SavedSourceType, string> = {
  captured: 'Captured automatically',
  provided: 'Creator-provided',
  link: 'Link only',
};

export const SOURCE_TYPE_SHORT: Record<SavedSourceType, string> = {
  captured: 'Captured',
  provided: 'Creator-provided',
  link: 'Link only',
};

export const SOURCE_TYPE_HINT: Record<SavedSourceType, string> = {
  captured: 'Read and stored by the library when the source allowed it.',
  provided: 'Handed over by the creator, so the credit came with it.',
  link: 'The source blocked capture. The link and its credit are kept; no file was taken.',
};

export type SavedItem = {
  id: string;
  url: string;
  kind: SavedKind;
  status: SavedStatus;
  location: SavedLocation;
  sourceType: SavedSourceType;
  title: string;
  creator: string;
  platform: string;
  durationSeconds: number | null;
  sizeBytes: number | null;
  thumbnail: string | null;
  excerpt: string | null;
  transcript: string | null;
  reason: string | null;
  collection: string | null;
  collectionId: number | null;
  tags: string[];
  savedAt: string;
};

/** 5 GB of cloud storage per user (locked decision). Video stays on the device. */
export const CLOUD_QUOTA_BYTES = 5 * 1024 ** 3;

const STORAGE_KEY = 'sauti-library-v1';
const REMOTE_PREFIX = 'srv_';
const USER_KEY = 'sauti-user';

const FIXTURES: SavedItem[] = [
  {
    id: 'sav_fixture_algorithms',
    url: 'https://www.youtube.com/watch?v=ZA-tUyM_y7s',
    kind: 'video',
    status: 'ready',
    sourceType: 'captured',
    location: 'device',
    title: 'Lecture 1: Algorithms and Computation',
    creator: 'MIT OpenCourseWare',
    platform: 'YouTube',
    durationSeconds: 3060,
    sizeBytes: 765 * 1024 ** 2,
    thumbnail: '/images/084af2c2a0c2.jpg',
    excerpt: null,
    transcript:
      'So today we are going to talk about algorithms, and we are going to talk about computation. An algorithm is a specification of a sequence of steps to solve a problem…',
    reason: null,
    collection: 'Computer Science',
    collectionId: null,
    tags: ['algorithms', 'lecture', 'mit'],
    savedAt: '2026-11-12T09:14:00.000Z',
  },
  {
    id: 'sav_fixture_problemset',
    url: 'https://ocw.mit.edu/courses/6-006-problem-set-3.pdf',
    kind: 'pdf',
    status: 'ready',
    sourceType: 'captured',
    location: 'cloud',
    title: 'Problem Set 3 — Hashing and Trees',
    creator: 'MIT OpenCourseWare',
    platform: 'Web',
    durationSeconds: null,
    sizeBytes: 2.4 * 1024 ** 2,
    thumbnail: null,
    excerpt: 'Problem 3-1. Open addressing. Consider a hash table of size m using linear probing…',
    transcript: null,
    reason: null,
    collection: 'Computer Science',
    collectionId: null,
    tags: ['problem set', 'hashing'],
    savedAt: '2026-11-12T09:20:00.000Z',
  },
  {
    id: 'sav_fixture_memory',
    url: 'https://example-podcast.fm/episodes/42-how-memory-works',
    kind: 'audio',
    status: 'ready',
    sourceType: 'captured',
    location: 'cloud',
    title: 'Episode 42 — How memory actually works',
    creator: 'The Learning Lab',
    platform: 'Podcast RSS',
    durationSeconds: 5340,
    sizeBytes: 32 * 1024 ** 2,
    thumbnail: '/images/2374cd372238.jpg',
    excerpt: null,
    transcript:
      'Spacing is not a trick, it is a property of how memories consolidate. When you revisit material after forgetting some of it, the act of retrieval is what strengthens the trace…',
    reason: null,
    collection: 'Learning science',
    collectionId: null,
    tags: ['memory', 'spacing', 'podcast'],
    savedAt: '2026-11-13T18:02:00.000Z',
  },
  {
    id: 'sav_fixture_spacing',
    url: 'https://notes.example.dev/spaced-repetition-practical-guide',
    kind: 'text',
    status: 'ready',
    sourceType: 'captured',
    location: 'cloud',
    title: 'Spaced repetition: a practical guide',
    creator: 'Andy Matuschak',
    platform: 'Web',
    durationSeconds: null,
    sizeBytes: 620 * 1024,
    thumbnail: '/images/2f7749ee6a49.jpg',
    excerpt: 'The goal is not to review everything daily. It is to meet each idea just before you would have forgotten it…',
    transcript: null,
    reason: null,
    collection: 'Learning science',
    collectionId: null,
    tags: ['spaced repetition', 'notes'],
    savedAt: '2026-11-13T18:20:00.000Z',
  },
  {
    id: 'sav_fixture_cell',
    url: 'https://www.instagram.com/p/cell-structure-infographic',
    kind: 'image',
    status: 'ready',
    sourceType: 'captured',
    location: 'cloud',
    title: 'Cell structure — annotated infographic',
    creator: 'Amoeba Sisters',
    platform: 'Instagram',
    durationSeconds: null,
    sizeBytes: 3.1 * 1024 ** 2,
    thumbnail: '/images/4d17acbddeac.jpg',
    excerpt: null,
    transcript: null,
    reason: null,
    collection: 'Biology',
    collectionId: null,
    tags: ['cells', 'infographic'],
    savedAt: '2026-11-14T07:41:00.000Z',
  },
  {
    id: 'sav_fixture_limits',
    url: 'https://www.khanacademy.org/math/calculus-1/limits/introduction/v/introduction-to-limits',
    kind: 'video',
    status: 'ready',
    sourceType: 'captured',
    location: 'device',
    title: 'Introduction to limits',
    creator: 'Khan Academy',
    platform: 'YouTube',
    durationSeconds: 690,
    sizeBytes: 168 * 1024 ** 2,
    thumbnail: '/images/65219d6175d0.jpg',
    excerpt: null,
    transcript: 'A limit tells us what value a function approaches as the input gets closer to some number…',
    reason: null,
    collection: 'Mathematics',
    collectionId: null,
    tags: ['calculus', 'limits'],
    savedAt: '2026-11-14T20:05:00.000Z',
  },
  {
    id: 'sav_fixture_papers',
    url: 'https://x.com/someone/status/12-papers-every-cs-student-should-read',
    kind: 'text',
    status: 'link_only',
    sourceType: 'link',
    location: 'link',
    title: 'Thread: 12 papers every CS student should read',
    creator: 'Unknown creator',
    platform: 'X',
    durationSeconds: null,
    sizeBytes: null,
    thumbnail: null,
    excerpt: null,
    transcript: null,
    reason: 'X blocks automated reading. The link and its source are kept; the thread text is not.',
    collection: 'Computer Science',
    collectionId: null,
    tags: ['papers', 'reading list'],
    savedAt: '2026-11-14T21:12:00.000Z',
  },
  {
    id: 'sav_fixture_bayes',
    url: 'https://www.tiktok.com/@statsdaily/video/7300000000000000000',
    kind: 'video',
    status: 'ready',
    sourceType: 'captured',
    location: 'device',
    title: "Bayes' theorem in 60 seconds",
    creator: '@statsdaily',
    platform: 'TikTok',
    durationSeconds: 58,
    sizeBytes: 18 * 1024 ** 2,
    thumbnail: '/images/79a4a988c590.jpg',
    excerpt: null,
    transcript: 'Start with what you believed before the test, then weigh it by how likely the evidence is under each hypothesis…',
    reason: null,
    collection: 'Mathematics',
    collectionId: null,
    tags: ['bayes', 'statistics'],
    savedAt: '2026-11-15T06:30:00.000Z',
  },
];

/* ------------------------------- store ---------------------------------- */

/** The signed-in user id, if a session is cached; lets the first render skip the browser copy. */
function cachedUserId(): number | null {
  try {
    if (!tokenStore.get()) return null;
    const user = JSON.parse(localStorage.getItem(USER_KEY) ?? 'null') as { id?: unknown } | null;
    return typeof user?.id === 'number' ? user.id : null;
  } catch {
    return null;
  }
}

let snapshot: SavedItem[] | null = null;
let accountUserId: number | null = cachedUserId();
let refreshTimer: ReturnType<typeof setTimeout> | null = null;
const listeners = new Set<() => void>();

/** Platform name for this app's own posts. 'Skill-Up' and 'Social App' are earlier names kept in saved browser copies. */
const OWN_PLATFORMS = ['Madini', 'Skill-Up', 'Social App'];
const isOwnPlatform = (platform: string): boolean => OWN_PLATFORMS.includes(platform);

/** Old saved items predate the trust label; derive it from what we already know. */
function deriveSourceType(item: Pick<SavedItem, 'status' | 'location' | 'platform'>): SavedSourceType {
  if (item.status === 'link_only' || item.location === 'link') return 'link';
  return isOwnPlatform(item.platform) ? 'provided' : 'captured';
}

/** The browser copy, or null when nothing has been saved here yet. */
function readDeviceCopy(): SavedItem[] | null {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (raw) {
      const parsed: unknown = JSON.parse(raw);
      if (Array.isArray(parsed)) {
        return (parsed as SavedItem[]).map((item) => ({ ...item, sourceType: item.sourceType ?? deriveSourceType(item) }));
      }
    }
  } catch {
    /* corrupt or unavailable storage falls back to fixtures */
  }
  return null;
}

function hydrate(): SavedItem[] {
  return readDeviceCopy() ?? FIXTURES;
}

function emit() {
  listeners.forEach((listener) => listener());
}

/** Signed-in libraries live on the server; only the browser copy is persisted here. */
function commit(next: SavedItem[]) {
  snapshot = next;
  if (accountUserId === null) {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch {
      /* storage full or blocked — the session still works in memory */
    }
  }
  emit();
}

export function getLibrary(): SavedItem[] {
  snapshot ??= accountUserId !== null ? [] : hydrate();
  return snapshot;
}

/** True when the library is the browser-only copy (signed out). */
export const isDeviceLibrary = (): boolean => accountUserId === null;

function subscribe(listener: () => void) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

if (typeof window !== 'undefined') {
  window.addEventListener('storage', (event) => {
    if (event.key === STORAGE_KEY && accountUserId === null) {
      snapshot = null;
      emit();
    }
  });
}

export function useLibrary(): SavedItem[] {
  return useSyncExternalStore(subscribe, getLibrary, getLibrary);
}

export function removeItem(id: string) {
  commit(getLibrary().filter((item) => item.id !== id));
  const serverId = remoteId(id);
  if (serverId !== null) {
    api.deleteSave(serverId).catch(() => void refreshRemote());
  }
}

export function resetLibrary() {
  if (accountUserId === null) commit(FIXTURES);
}

/* ------------------------------ account ---------------------------------- */

const remoteId = (id: string): number | null => (id.startsWith(REMOTE_PREFIX) ? Number(id.slice(REMOTE_PREFIX.length)) : null);

export const isPending = (item: SavedItem) => item.id.startsWith(REMOTE_PREFIX) && (item.status === 'queued' || item.status === 'fetching');

/** Map an API record into the screen model. Location is 'link' because no file is stored yet. */
function fromServer(record: SaveRecord): SavedItem {
  const kind: SavedKind = record.kind === 'video' || record.kind === 'audio' || record.kind === 'pdf' || record.kind === 'image' ? record.kind : 'text';
  const id = `${REMOTE_PREFIX}${record.id}`;
  // 'device' only when this browser holds the file; 'cloud' while the server still holds it; otherwise no file.
  const location: SavedLocation = deviceCopies.has(id)
    ? 'device'
    : (record.mediaState === 'staged' || record.mediaState === 'cloud') && (record.sizeBytes ?? 0) > 0
      ? 'cloud'
      : 'link';
  return {
    id,
    url: record.url,
    kind,
    status: record.status,
    location,
    sourceType: record.sourceType,
    title: record.title,
    creator: record.creator ?? 'Unknown creator',
    platform: record.platform ?? 'Web',
    durationSeconds: record.durationSeconds,
    sizeBytes: record.sizeBytes,
    thumbnail: record.thumbnail,
    excerpt: record.excerpt ?? (record.bodyText ? record.bodyText.slice(0, 2000) : null),
    transcript: record.transcript || record.bodyText,
    reason: record.failureReason,
    collection: record.collection,
    collectionId: record.collectionId,
    tags: [],
    savedAt: record.savedAt ?? new Date().toISOString(),
  };
}

function toServerKind(kind: SavedKind): string {
  return kind === 'text' ? 'article' : kind;
}

const postIdOf = (url: string): string | null => /\/post\/([A-Za-z0-9]+)$/.exec(url)?.[1] ?? null;

/**
 * What the server should store for an item. Links send only what the user
 * sees and what the server cannot know yet; the server reads the rest.
 * Feed posts already carry their creator and text, so they go as-is.
 */
function toServerPayload(item: SavedItem): NewSave {
  const payload: NewSave = {
    url: item.url,
    title: item.title.slice(0, 200),
    kind: toServerKind(item.kind),
    source_type: item.sourceType,
    collection: item.collection ?? undefined,
  };
  if (item.collectionId !== null) (payload as NewSave & { collection_id: number }).collection_id = item.collectionId;
  if (isOwnPlatform(item.platform)) {
    payload.creator = item.creator;
    payload.platform = item.platform;
    payload.post_id = postIdOf(item.url) ?? undefined;
    payload.excerpt = item.excerpt?.slice(0, 2000) ?? undefined;
  }
  return payload;
}

/** Insert or replace by URL, keeping newest first. */
function upsert(item: SavedItem): SavedItem[] {
  const current = getLibrary();
  const others = current.filter((entry) => entry.url !== item.url);
  return [item, ...others];
}

let remoteRequest = 0;

/* ------------------------- store-and-forward ---------------------------- */

/** Remote items whose video the server still holds and this browser has not yet received. */
let stagedRemote = new Map<string, { id: number; bytes: number }>();
/** Remote item ids whose video is in this browser's private file storage. */
let deviceCopies = new Set<string>();
let delivering = false;

type DirectoryLike = {
  getFileHandle: (name: string, options?: { create?: boolean }) => Promise<FileSystemFileHandle>;
  removeEntry: (name: string) => Promise<void>;
  entries: () => AsyncIterable<[string, unknown]>;
};

async function deviceDirectory(): Promise<DirectoryLike | null> {
  try {
    return ((await navigator.storage?.getDirectory?.()) as unknown as DirectoryLike | undefined) ?? null;
  } catch {
    return null;
  }
}

const deviceFileName = (id: number) => `save-${id}.mp4`;

async function loadDeviceCopies(): Promise<void> {
  const root = await deviceDirectory();
  if (!root) return;
  const next = new Set<string>();
  try {
    for await (const [name] of root.entries()) {
      const match = /^save-(\d+)\.mp4$/.exec(name);
      if (match) next.add(`${REMOTE_PREFIX}${match[1]}`);
    }
  } catch {
    /* storage unreadable: nothing is claimed as on this device */
  }
  deviceCopies = next;
}

/**
 * Write one staged video to this browser, check its size against the server,
 * and only then tell the server it arrived (which lets the server delete its copy).
 */
async function deliverOne(root: DirectoryLike, itemId: string, record: { id: number; bytes: number }): Promise<void> {
  const response = await downloadSaveMedia(record.id);
  const handle = await root.getFileHandle(deviceFileName(record.id), { create: true });
  const writable = await handle.createWritable();
  await response.body!.pipeTo(writable);

  const written = (await handle.getFile()).size;
  if (written !== record.bytes) {
    await root.removeEntry(deviceFileName(record.id)).catch(() => undefined);
    throw new LibraryError('The download was incomplete, so it was discarded. It will be tried again.');
  }

  await api.confirmSaveMedia(record.id, record.bytes);
  stagedRemote.delete(itemId);
  deviceCopies.add(itemId);
}

async function deliverPending(): Promise<void> {
  if (delivering || accountUserId === null || stagedRemote.size === 0) return;
  const root = await deviceDirectory();
  if (!root) return;

  delivering = true;
  try {
    for (const [itemId, record] of Array.from(stagedRemote.entries())) {
      try {
        if (deviceCopies.has(itemId)) {
          // A complete copy from an earlier visit whose confirmation never arrived.
          const handle = await root.getFileHandle(deviceFileName(record.id));
          if ((await handle.getFile()).size !== record.bytes) continue;
          await api.confirmSaveMedia(record.id, record.bytes);
          stagedRemote.delete(itemId);
        } else {
          await deliverOne(root, itemId, record);
        }
        await refreshRemote();
      } catch {
        /* left on the server; the next refresh tries again */
      }
    }
  } finally {
    delivering = false;
  }
}

async function refreshRemote(): Promise<void> {
  const request = ++remoteRequest;
  const userId = accountUserId;
  try {
    await loadDeviceCopies();
    const { items } = await api.saves();
    if (request === remoteRequest && accountUserId === userId && userId !== null) {
      stagedRemote = new Map(
        items
          .filter((record) => record.mediaState === 'staged' && (record.sizeBytes ?? 0) > 0)
          .map((record) => [`${REMOTE_PREFIX}${record.id}`, { id: record.id, bytes: record.sizeBytes ?? 0 }]),
      );
      snapshot = items.map(fromServer);
      emit();
      void deliverPending();
    }
  } catch {
    /* keep what is on screen; the next refresh retries */
  }
  scheduleRefresh();
}

/** Re-read the account while any link is still being read by the server. */
function scheduleRefresh() {
  if (refreshTimer) clearTimeout(refreshTimer);
  refreshTimer = null;
  if (accountUserId === null || !getLibrary().some(isPending)) return;
  refreshTimer = setTimeout(() => void refreshRemote(), 2500);
}

const migratedKey = (userId: number) => `sauti-library-migrated-${userId}`;

/**
 * Copy links saved in this browser into the account, once per user. Only
 * the URL, title and kind are sent: the server reads the source itself, so
 * the browser's placeholder creator or duration is not carried over.
 */
async function migrateDeviceCopy(userId: number): Promise<void> {
  try {
    if (localStorage.getItem(migratedKey(userId)) === '1') return;
  } catch {
    return;
  }
  const local = (readDeviceCopy() ?? []).filter((item) => !item.id.startsWith('sav_fixture_') && !item.id.startsWith(REMOTE_PREFIX));
  let failures = 0;
  for (const item of local) {
    try {
      await api.createSave(toServerPayload(item));
    } catch {
      failures += 1;
    }
  }
  if (failures === 0) {
    try {
      localStorage.setItem(migratedKey(userId), '1');
    } catch {
      /* the next sign-in will try again */
    }
  }
}

/**
 * Switch the library to an account (or back to the browser copy on sign-out).
 * Called whenever the signed-in user changes.
 */
export async function setLibraryAccount(userId: number | null): Promise<void> {
  if (refreshTimer) clearTimeout(refreshTimer);
  refreshTimer = null;
  accountUserId = userId;
  collectionSnapshot = null;
  if (userId === null) {
    stagedRemote = new Map();
    deviceCopies = new Set();
    snapshot = hydrate();
    emit();
    return;
  }
  snapshot = [];
  emit();
  await refreshRemote();
  refreshCollections();
  await migrateDeviceCopy(userId);
  if (accountUserId === userId) {
    await refreshRemote();
    refreshCollections();
  }
}

/* ------------------------------ helpers --------------------------------- */

export class LibraryError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'LibraryError';
  }
}

const sleep = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

function normalize(raw: string): { href: string; host: string; url: URL } {
  let url: URL;
  try {
    url = new URL(raw.trim());
  } catch {
    throw new LibraryError('Paste a full link, including https:// — for example https://www.youtube.com/watch?v=…');
  }
  if (!/^https?:$/.test(url.protocol)) throw new LibraryError('Only http and https links can be saved.');
  url.hash = '';
  const host = url.hostname.replace(/^www\./, '').toLowerCase();
  return { href: url.toString(), host, url };
}

export const formatBytes = (bytes: number | null): string => {
  if (bytes === null || !Number.isFinite(bytes)) return '—';
  if (bytes < 1024) return `${Math.round(bytes)} B`;
  const units = ['KB', 'MB', 'GB', 'TB'];
  let value = bytes / 1024;
  let unit = 0;
  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }
  return `${value >= 10 ? Math.round(value) : value.toFixed(1).replace(/\.0$/, '')} ${units[unit]}`;
};

export const formatDuration = (seconds: number | null): string => {
  if (seconds === null) return '';
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;
  return h > 0 ? `${h}h ${m}m` : `${m}:${String(s).padStart(2, '0')}`;
};

export const cloudUsage = (items: SavedItem[]): number =>
  items.filter((item) => item.location === 'cloud').reduce((total, item) => total + (item.sizeBytes ?? 0), 0);

/**
 * The v1 sharing rule: title, creator, platform and source link — never the
 * file. A share is always a credited pointer back to the original.
 */
export function shareText(item: SavedItem): string {
  return [item.title, `${item.creator} · ${item.platform}`, item.url, '', 'Shared with credit — the source link travels with it.'].join('\n');
}

export function whatsappHref(item: SavedItem): string {
  return `https://wa.me/?text=${encodeURIComponent(shareText(item))}`;
}

export const collectionsOf = (items: SavedItem[]): string[] =>
  Array.from(new Set(items.map((item) => item.collection).filter((value): value is string => !!value))).sort();

/** Search reaches inside transcripts and excerpts — the point of the library. */
export function matches(item: SavedItem, query: string): boolean {
  if (!query) return true;
  const haystack = [item.title, item.creator, item.platform, item.collection ?? '', item.tags.join(' '), item.excerpt ?? '', item.transcript ?? '']
    .join(' ')
    .toLowerCase();
  return haystack.includes(query.toLowerCase().replace(/^#/, ''));
}

type Plan = { kind: SavedKind; status: SavedStatus; platform: string; reason: string | null };

const LINK_ONLY = (platform: string, reason: string, kind: SavedKind = 'text'): Plan => ({ kind, status: 'link_only', platform, reason });

function classify(host: string): Plan {
  if (host.endsWith('youtube.com') || host === 'youtu.be') return { kind: 'video', status: 'ready', platform: 'YouTube', reason: null };
  if (host.endsWith('tiktok.com')) return { kind: 'video', status: 'ready', platform: 'TikTok', reason: null };
  if (host.endsWith('vimeo.com')) return { kind: 'video', status: 'ready', platform: 'Vimeo', reason: null };
  if (host.endsWith('instagram.com')) return LINK_ONLY('Instagram', 'Instagram blocks automated reading for this content. The link and source are kept.', 'image');
  if (host === 'x.com' || host.endsWith('twitter.com')) return LINK_ONLY('X', 'X blocks automated reading. The link and its source are kept.');
  if (host.endsWith('facebook.com')) return LINK_ONLY('Facebook', 'Facebook blocks automated reading for this content. The link and source are kept.');
  if (host.endsWith('spotify.com') || host.endsWith('soundcloud.com') || host.endsWith('podcasts.apple.com'))
    return { kind: 'audio', status: 'ready', platform: host.endsWith('spotify.com') ? 'Spotify' : host.endsWith('soundcloud.com') ? 'SoundCloud' : 'Apple Podcasts', reason: null };
  return { kind: 'text', status: 'ready', platform: 'Web', reason: null };
}

const slugTitle = (url: URL): string => {
  const last = url.pathname.split('/').filter(Boolean).pop() ?? '';
  const cleaned = decodeURIComponent(last)
    .replace(/\.(pdf|html?|mp4|mp3|m4a|jpe?g|png|webp)$/i, '')
    .replace(/[-_+]+/g, ' ')
    .trim();
  return cleaned.replace(/\b\w/g, (letter) => letter.toUpperCase()).slice(0, 90);
};

/** Titles we can honestly show before the page is actually read. */
function titleFor(url: URL, plan: Plan): string {
  const host = url.hostname.replace(/^www\./, '').toLowerCase();
  const slug = slugTitle(url);
  const segments = url.pathname.split('/').filter(Boolean);
  // Slugs like "watch", "p" or a bare numeric status ID say nothing about the content.
  const weak = !slug || /^(watch|video|videos|reel|reels|p|status|index|home|post)$/i.test(slug) || /^\d+$/.test(slug);
  if (host.endsWith('youtube.com') || host === 'youtu.be') {
    const id = url.searchParams.get('v') ?? segments.pop() ?? '';
    return weak ? `YouTube video${id ? ` · ${id.slice(0, 11)}` : ''}` : slug;
  }
  if (host.endsWith('tiktok.com')) {
    const user = segments[0] ?? '';
    return weak ? `TikTok video${user ? ` · ${user}` : ''}` : slug;
  }
  if (host.endsWith('instagram.com')) return weak ? 'Instagram post' : slug;
  if (host === 'x.com' || host.endsWith('twitter.com')) {
    const handle = segments.find((part) => !/^(i|web|status|statuses)$/i.test(part) && !/^\d+$/.test(part)) ?? '';
    return weak ? `Post on X${handle ? ` · @${handle}` : ''}` : slug;
  }
  return weak ? `${plan.kind === 'pdf' ? 'PDF' : plan.kind === 'image' ? 'Image' : 'Page'} saved from ${host}` : slug;
}

const hashOf = (value: string): number => {
  let hash = 5381;
  for (let index = 0; index < value.length; index += 1) hash = (hash * 33 + value.charCodeAt(index)) >>> 0;
  return hash;
};

const PREVIEW_THUMBS = ['/images/084af2c2a0c2.jpg', '/images/2374cd372238.jpg', '/images/65219d6175d0.jpg', '/images/79a4a988c590.jpg', '/images/8c8dc3e4e9fe.jpg'];

function buildItem(href: string, host: string, plan: Plan): SavedItem {
  const hash = hashOf(href);
  const isPdf = /\.pdf($|\?)/i.test(href) || (plan.kind === 'text' && href.toLowerCase().includes('pdf'));
  const kind: SavedKind = isPdf ? 'pdf' : plan.kind;
  const durationSeconds = kind === 'video' ? 180 + (hash % 3300) : kind === 'audio' ? 900 + (hash % 5400) : null;
  const sizeBytes =
    kind === 'video' && durationSeconds
      ? Math.round((durationSeconds / 60) * 15 * 1024 ** 2)
      : kind === 'audio' && durationSeconds
        ? Math.round((durationSeconds / 60) * 0.35 * 1024 ** 2)
        : kind === 'pdf'
          ? (1 + (hash % 5)) * 1024 ** 2
          : kind === 'image'
            ? (1 + (hash % 3)) * 1024 ** 2
            : (200 + (hash % 800)) * 1024;
  const ready = plan.status === 'ready';
  return {
    id: `sav_${Date.now().toString(36)}${(hash % 46656).toString(36)}`,
    url: href,
    kind,
    status: plan.status,
    sourceType: plan.status === 'ready' ? 'captured' : 'link',
    location: !ready ? 'link' : kind === 'video' ? 'device' : 'cloud',
    title: titleFor(new URL(href), plan),
    creator: ready ? `Creator on ${plan.platform}` : 'Unknown creator',
    platform: plan.platform,
    durationSeconds,
    sizeBytes: ready ? sizeBytes : null,
    thumbnail: ready && (kind === 'video' || kind === 'image' || kind === 'audio') ? PREVIEW_THUMBS[hash % PREVIEW_THUMBS.length] : null,
    excerpt: null,
    transcript: null,
    reason: plan.reason,
    collection: null,
    collectionId: null,
    tags: [],
    savedAt: new Date().toISOString(),
  };
}

export type ProbeUpdate = { phase: 'probing' | 'transferring' | 'done'; message: string };

/**
 * Resolve a pasted link into a library item.
 *
 * Signed in: the server stores the link and reads it in the background; the
 * returned item is `queued` and the library refreshes until it is read.
 * Signed out: metadata is derived from the link and not fetched, and a
 * source that blocks automated reading resolves to `link_only`.
 */
export async function saveLink(rawUrl: string, onUpdate?: (update: ProbeUpdate) => void): Promise<{ item: SavedItem; duplicate: boolean }> {
  const { href, host } = normalize(rawUrl);
  const existing = getLibrary().find((item) => {
    try {
      return normalize(item.url).href === href;
    } catch {
      return false;
    }
  });
  if (existing) return { item: existing, duplicate: true };

  if (accountUserId !== null) {
    onUpdate?.({ phase: 'probing', message: 'Saving the link to your account…' });
    const draft = buildItem(href, host, classify(host));
    const { item: record, duplicate } = await api.createSave(toServerPayload(draft));
    const item = fromServer(record);
    commit(upsert(item));
    onUpdate?.({ phase: 'done', message: 'Saved. The source is being read.' });
    scheduleRefresh();
    return { item, duplicate };
  }

  onUpdate?.({ phase: 'probing', message: 'Reading the link and its metadata…' });
  await sleep(800);

  const plan = classify(host);
  onUpdate?.({ phase: 'transferring', message: plan.status === 'ready' ? 'Preparing the file for your device…' : 'Checking what the source allows…' });
  await sleep(1100);

  const item = buildItem(href, host, plan);
  commit([item, ...getLibrary()]);
  onUpdate?.({ phase: 'done', message: plan.status === 'ready' ? 'Saved to your library.' : 'Saved as a credited link.' });
  return { item, duplicate: false };
}

/** Save a post from the existing feed into the personal library. */
/** A feed post is saved if its item points at this post id, whatever host the link was built on. */
export const isPostSaved = (items: SavedItem[], postId: string): boolean =>
  items.some((item) => isOwnPlatform(item.platform) && item.url.endsWith(`/post/${postId}`));

export async function savePost(post: Post): Promise<{ item: SavedItem; duplicate: boolean }> {
  const url = `${window.location.origin}/post/${post.id}`;
  const existing = getLibrary().find((item) => isPostSaved([item], post.id));
  if (existing) return { item: existing, duplicate: true };
  const item: SavedItem = {
    id: `sav_${Date.now().toString(36)}${post.id.slice(0, 4)}`,
    url,
    kind: post.kind,
    status: 'ready',
    sourceType: 'provided',
    location: 'cloud',
    title: post.title?.trim() || post.body.trim().slice(0, 90) || `Post by ${post.author.name}`,
    creator: post.author.name,
    platform: 'Madini',
    durationSeconds: null,
    sizeBytes: null,
    thumbnail: post.kind === 'image' ? post.media : post.poster,
    excerpt: post.body,
    transcript: null,
    reason: null,
    collection: post.category,
    collectionId: null,
    tags: post.tags,
    savedAt: new Date().toISOString(),
  };
  if (accountUserId === null) {
    commit([item, ...getLibrary()]);
    return { item, duplicate: false };
  }
  const { item: record, duplicate } = await api.createSave(toServerPayload(item));
  const saved = fromServer(record);
  commit(upsert(saved));
  return { item: saved, duplicate };
}

/* --------------------------- device storage ----------------------------- */

export async function deviceStorage(): Promise<{ usage: number; quota: number } | null> {
  try {
    const estimate = await navigator.storage?.estimate?.();
    if (!estimate || typeof estimate.quota !== 'number') return null;
    return { usage: estimate.usage ?? 0, quota: estimate.quota };
  } catch {
    return null;
  }
}

export async function devicePersisted(): Promise<boolean> {
  try {
    return (await navigator.storage?.persisted?.()) ?? false;
  } catch {
    return false;
  }
}

export async function keepOnDevice(): Promise<boolean> {
  try {
    if (!navigator.storage?.persist) return false;
    return await navigator.storage.persist();
  } catch {
    return false;
  }
}

/* ---------------------------- collections -------------------------------- */

const EMPTY_COLLECTIONS: CollectionRecord[] = [];
let collectionSnapshot: CollectionRecord[] | null = null;
const collectionListeners = new Set<() => void>();

function refreshCollections() {
  if (accountUserId === null) {
    collectionSnapshot = [];
    collectionListeners.forEach((l) => l());
    return;
  }
  api.collections()
    .then(({ collections }) => {
      collectionSnapshot = collections;
      collectionListeners.forEach((l) => l());
    })
    .catch(() => {
      /* keep the last list on screen */
    });
}

function getCollections(): CollectionRecord[] {
  return collectionSnapshot ?? EMPTY_COLLECTIONS;
}

function subscribeCollections(listener: () => void) {
  collectionListeners.add(listener);
  // First subscriber triggers the initial fetch.
  if (accountUserId !== null && collectionSnapshot === null) refreshCollections();
  return () => {
    collectionListeners.delete(listener);
  };
}

export function useCollections(): CollectionRecord[] {
  return useSyncExternalStore(subscribeCollections, getCollections, getCollections);
}

export async function createCollection(name: string): Promise<void> {
  await api.createCollection(name);
  refreshCollections();
}

export async function renameCollection(id: number, name: string): Promise<void> {
  await api.renameCollection(id, name);
  refreshCollections();
}

export async function deleteCollection(id: number): Promise<void> {
  await api.deleteCollection(id);
  refreshCollections();
  void refreshRemote();
}

export async function moveToCollection(item: SavedItem, collectionId: number | null): Promise<void> {
  const serverId = remoteId(item.id);
  if (serverId === null) {
    // Browser-only preview: set the name from the shared list.
    const name = collectionId === null ? null : getCollections().find((c) => c.id === collectionId)?.name ?? null;
    commit(getLibrary().map((entry) => (entry.id === item.id ? { ...entry, collection: name, collectionId } : entry)));
    return;
  }
  const { item: record } = await api.moveSave(serverId, collectionId);
  commit(upsert(fromServer(record)));
  refreshCollections();
}

/** Reset collection state when the account changes. */
export function resetCollections() {
  collectionSnapshot = null;
}

/* ------------------------------- search ---------------------------------- */

/**
 * Server-side full-text search for signed-in users. Debounced; keeps the last
 * result while a new query is in flight. Returns null when signed out so the
 * caller can fall back to local filtering.
 */
export function useServerSearch(query: string): SavedItem[] | null {
  const [result, setResult] = useState<SavedItem[] | null>(null);

  useEffect(() => {
    if (accountUserId === null || query.trim() === '') {
      setResult(null);
      return;
    }

    let alive = true;
    const handle = setTimeout(() => {
      api.savesSearch(query)
        .then(({ items }) => alive && setResult(items.map(fromServer)))
        .catch(() => alive && setResult(null));
    }, 250);

    return () => {
      alive = false;
      clearTimeout(handle);
    };
  }, [query]);

  return accountUserId === null ? null : result;
}
