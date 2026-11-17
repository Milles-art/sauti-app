import React, { useContext, useEffect, useMemo, useRef, useState } from 'react';
import {
  BadgeCheck,
  Bookmark,
  Cloud,
  Copy,
  Download,
  ExternalLink,
  FileText,
  HardDrive,
  Headphones,
  Image as ImageIcon,
  Library,
  Link2,
  Loader2,
  Lock,
  Search,
  Share2,
  Smartphone,
  Trash2,
  UserRound,
  Video,
  WifiOff,
  X,
  type LucideIcon,
} from 'lucide-react';
import { api, type CollectionRecord, type Post, type User } from './api';
import { AuthContext, Link, PageHeading, ToastContext } from './ui';
import {
  CLOUD_QUOTA_BYTES,
  SOURCE_TYPE_HINT,
  isDeviceLibrary,
  isPending,
  isPostSaved,
  setLibraryAccount,
  SOURCE_TYPE_SHORT,
  SOURCE_TYPE_LABEL,
  cloudUsage,
  collectionsOf,
  createCollection,
  deleteCollection,
  renameCollection,
  useCollections,
  devicePersisted,
  deviceStorage,
  formatBytes,
  formatDuration,
  keepOnDevice,
  matches,
  moveToCollection,
  removeItem,
  resetLibrary,
  saveLink,
  savePost,
  useLibrary,
  useServerSearch,
  whatsappHref,
  type SavedItem,
  type SavedKind,
  type SavedSourceType,
  type SavedStatus,
} from './library';

const KIND_META: Record<SavedKind, { label: string; Icon: LucideIcon }> = {
  video: { label: 'Video', Icon: Video },
  audio: { label: 'Audio', Icon: Headphones },
  text: { label: 'Article', Icon: FileText },
  pdf: { label: 'PDF', Icon: FileText },
  image: { label: 'Image', Icon: ImageIcon },
};

const KINDS: Array<SavedKind | 'all'> = ['all', 'video', 'audio', 'text', 'pdf', 'image'];

function LocationBadge({ item }: { item: SavedItem }) {
  if (item.location === 'device')
    return (
      <span className="badge-loc badge-device">
        <Smartphone size={12} /> On this device
      </span>
    );
  if (item.location === 'cloud')
    return (
      <span className="badge-loc badge-cloud">
        <Cloud size={12} /> In your library
      </span>
    );
  return (
    <span className="badge-loc badge-link">
      <Link2 size={12} /> No file kept
    </span>
  );
}

const STATUS_LABEL: Partial<Record<SavedStatus, string>> = {
  queued: 'Waiting to be read',
  fetching: 'Reading the link…',
  failed: 'Could not read',
  quota: 'Storage full',
};

/** Shown in place of the location badge while the server reads a link, or when it failed. */
function StatusBadge({ item }: { item: SavedItem }) {
  const pending = isPending(item);
  return (
    <span className={`badge-loc ${pending ? 'badge-link' : 'badge-failed'}`} title={item.reason ?? undefined}>
      {pending ? <Loader2 className="spin" size={12} /> : <Link2 size={12} />} {STATUS_LABEL[item.status]}
    </span>
  );
}

/** Switches the library between the browser copy and the signed-in account. */
export function LibrarySync({ user }: { user: User | null }) {
  const userId = user?.id ?? null;
  useEffect(() => {
    void setLibraryAccount(userId);
  }, [userId]);
  return null;
}

const SOURCE_ICON: Record<SavedSourceType, LucideIcon> = {
  captured: BadgeCheck,
  provided: UserRound,
  link: Link2,
};

/** Trust label: says where the material came from, on every item. */
function SourceBadge({ item, verbose = false }: { item: SavedItem; verbose?: boolean }) {
  const Icon = SOURCE_ICON[item.sourceType];
  return (
    <span
      className={`badge-source badge-source-${item.sourceType}`}
      title={SOURCE_TYPE_HINT[item.sourceType]}
    >
      <Icon size={11} /> {verbose ? SOURCE_TYPE_LABEL[item.sourceType] : SOURCE_TYPE_SHORT[item.sourceType]}
    </span>
  );
}

function OfflineBadge() {
  return (
    <span className="badge-loc badge-offline" title="Available without an internet connection">
      <WifiOff size={12} /> Offline
    </span>
  );
}

function CollectionPicker({ item, onMove }: { item: SavedItem; onMove: (id: number | null) => void }) {
  const collections = useCollections();
  return (
    <select
      aria-label="Move to collection"
      value={item.collectionId ?? ''}
      onChange={(e) => onMove(e.target.value ? Number(e.target.value) : null)}
    >
      <option value="">No collection</option>
      {collections.map((c) => (
        <option key={c.id} value={c.id}>{c.name}</option>
      ))}
    </select>
  );
}

function CollectionsPanel() {
  const collections = useCollections();
  const notify = useContext(ToastContext);
  const [name, setName] = useState('');
  const [editing, setEditing] = useState<CollectionRecord | null>(null);
  const [editName, setEditName] = useState('');
  const [busy, setBusy] = useState(false);

  const add = async () => {
    if (!name.trim() || busy) return;
    setBusy(true);
    try {
      await createCollection(name.trim());
      setName('');
      notify('Collection created');
    } catch (caught) {
      notify(caught instanceof Error ? caught.message : 'Could not create the collection.');
    } finally {
      setBusy(false);
    }
  };

  const saveRename = async () => {
    if (!editing || !editName.trim() || busy) return;
    setBusy(true);
    try {
      await renameCollection(editing.id, editName.trim());
      setEditing(null);
      notify('Collection renamed');
    } catch (caught) {
      notify(caught instanceof Error ? caught.message : 'Could not rename the collection.');
    } finally {
      setBusy(false);
    }
  };

  const remove = async (collection: CollectionRecord) => {
    if (!window.confirm(`Delete “${collection.name}”? Items stay in your library.`)) return;
    setBusy(true);
    try {
      await deleteCollection(collection.id);
      notify('Collection deleted');
    } catch {
      notify('Could not delete the collection.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="collections-panel" aria-label="Collections">
      <div className="collections-head">
        <h2>Collections</h2>
        <span className="muted">{collections.length} {collections.length === 1 ? 'folder' : 'folders'}</span>
      </div>
      <div className="collections-add">
        <input
          value={name}
          onChange={(e) => setName(e.target.value)}
          onKeyDown={(e) => e.key === 'Enter' && add()}
          placeholder="New collection name"
          aria-label="New collection name"
        />
        <button className="button secondary small" onClick={add} disabled={busy || !name.trim()}>
          <Library size={14} /> Add
        </button>
      </div>
      {collections.length > 0 && (
        <ul className="collection-list">
          {collections.map((c) => (
            <li key={c.id}>
              {editing?.id === c.id ? (
                <>
                  <input
                    value={editName}
                    onChange={(e) => setEditName(e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && saveRename()}
                    aria-label="Rename collection"
                    autoFocus
                  />
                  <button className="button secondary small" onClick={saveRename} disabled={busy}>Save</button>
                  <button className="button ghost small" onClick={() => setEditing(null)}>Cancel</button>
                </>
              ) : (
                <>
                  <span className="collection-name">{c.name}</span>
                  <span className="muted collection-count">{c.itemCount} items</span>
                  <button className="button ghost small" onClick={() => { setEditing(c); setEditName(c.name); }}>Rename</button>
                  <button className="button ghost small danger" onClick={() => remove(c)} disabled={busy}>Delete</button>
                </>
              )}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/* -------------------------------- Library -------------------------------- */

export function LibraryPage() {
  const items = useLibrary();
  const notify = useContext(ToastContext);
  const [query, setQuery] = useState('');
  const [kind, setKind] = useState<SavedKind | 'all'>('all');
  const [collection, setCollection] = useState('all');
  const [selected, setSelected] = useState<SavedItem | null>(null);
  const [device, setDevice] = useState<{ usage: number; quota: number } | null>(null);
  const [serverUsage, setServerUsage] = useState<number | null>(null);
  const { user } = useContext(AuthContext);
  const serverResults = useServerSearch(query);

  useEffect(() => {
    let alive = true;
    void deviceStorage().then((value) => alive && setDevice(value));
    return () => {
      alive = false;
    };
  }, []);

  useEffect(() => {
    let alive = true;
    if (user) {
      void api.saveUsage().then((u) => alive && setServerUsage(u.used)).catch(() => alive && setServerUsage(null));
    } else {
      setServerUsage(null);
    }
    return () => {
      alive = false;
    };
  }, [user, items]);

  const collections = collectionsOf(items);
  const cloud = serverUsage ?? cloudUsage(items);
  const quotaPercent = Math.min(100, Math.round((cloud / CLOUD_QUOTA_BYTES) * 100));
  const deviceItems = items.filter((item) => item.location === 'device');
  const deviceBytes = deviceItems.reduce((total, item) => total + (item.sizeBytes ?? 0), 0);

  const filtered = useMemo(() => {
    // Signed in: FTS results arrive from the server (searches inside transcripts
    // and PDF text). Signed out: filter locally. The type/collection chips
    // still narrow the result set in both cases.
    const source = serverResults ?? items.filter((item) => matches(item, query));
    return source.filter((item) => (kind === 'all' || item.kind === kind) && (collection === 'all' || item.collection === collection));
  }, [items, kind, collection, query, serverResults]);

  return (
    <>
      <PageHeading title="My Library" eyebrow="Everything you kept" subtitle="Saved material stays here — searchable, dated, and credited to its source.">
        <Link className="button primary small" href="/downloader">
          <Download size={16} /> Save a link
        </Link>
      </PageHeading>

      {isDeviceLibrary() && (
        <div className="preview-note" role="note">
          <span>
            <strong>Stored in this browser only.</strong> Sign in to keep your library on your account. Saved links are read by the server; no video
            files are stored yet.
          </span>
          <button
            className="button ghost small"
            onClick={() => {
              resetLibrary();
              notify('Preview library restored');
            }}
          >
            Reset preview
          </button>
        </div>
      )}

      <section className="lib-stats" aria-label="Library summary">
        <div className="stat-card">
          <span className="stat-icon">
            <Library size={16} />
          </span>
          <p className="stat-value">{items.length}</p>
          <p className="stat-label">items saved</p>
        </div>
        <div className="stat-card">
          <span className="stat-icon">
            <Smartphone size={16} />
          </span>
          <p className="stat-value">{deviceItems.length}</p>
          <p className="stat-label">on this device · {formatBytes(deviceBytes)}</p>
        </div>
        <div className="stat-card stat-cloud">
          <span className="stat-icon">
            <Cloud size={16} />
          </span>
          <p className="stat-value">{formatBytes(cloud)}</p>
          <p className="stat-label">of {formatBytes(CLOUD_QUOTA_BYTES)} cloud</p>
          <div className="quota-bar" role="img" aria-label={`Cloud storage ${quotaPercent}% used`}>
            <span style={{ width: `${Math.max(quotaPercent, cloud > 0 ? 2 : 0)}%` }} />
          </div>
        </div>
        <div className="stat-card">
          <span className="stat-icon">
            <HardDrive size={16} />
          </span>
          <p className="stat-value">{device ? formatBytes(device.usage) : '—'}</p>
          <p className="stat-label">{device ? `browser data of ${formatBytes(device.quota)} available` : 'device usage unavailable'}</p>
        </div>
      </section>

      {user && <CollectionsPanel />}

      <div className="lib-toolbar">
        <label className="search-field lib-search">
          <Search size={17} />
          <input
            type="search"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            placeholder="Search titles, creators, transcripts, and PDF text"
            aria-label="Search your library"
          />
          {query && (
            <button className="icon-button" aria-label="Clear search" onClick={() => setQuery('')}>
              <X size={15} />
            </button>
          )}
        </label>
        <label className="lib-select">
          <span className="sr-only">Collection</span>
          <select value={collection} onChange={(event) => setCollection(event.target.value)} aria-label="Filter by collection">
            <option value="all">All collections</option>
            {collections.map((name) => (
              <option key={name} value={name}>
                {name}
              </option>
            ))}
          </select>
        </label>
      </div>

      <div className="lib-filters" role="group" aria-label="Filter by type">
        {KINDS.map((value) => {
          const meta = value === 'all' ? null : KIND_META[value];
          return (
            <button
              key={value}
              className={`filter-chip${kind === value ? ' active' : ''}`}
              aria-pressed={kind === value}
              onClick={() => setKind(value)}
            >
              {meta ? <meta.Icon size={14} /> : null}
              {meta ? meta.label : 'All'}
            </button>
          );
        })}
      </div>

      {filtered.length === 0 ? (
        <div className="empty-state">
          <div className="empty-header">
            <span className="empty-icon">
              <Library size={24} />
            </span>
            <h2>{items.length === 0 ? 'Your library is empty' : 'Nothing matches that'}</h2>
            <p>{items.length === 0 ? 'Paste a link on the Downloader and it will appear here.' : 'Try a different word, type, or collection.'}</p>
          </div>
          <Link className="button primary" href="/downloader">
            <Download size={16} /> Save a link
          </Link>
        </div>
      ) : (
        <div className="lib-grid">
          {filtered.map((item) => {
            const meta = KIND_META[item.kind];
            return (
              <button key={item.id} className="lib-card" onClick={() => setSelected(item)} aria-label={`Open ${item.title}`}>
                <span className="lib-card-media">
                  {item.thumbnail ? <img src={item.thumbnail} alt="" loading="lazy" /> : <span className="lib-card-fallback"><meta.Icon size={26} /></span>}
                  <span className="lib-kind">
                    <meta.Icon size={12} /> {meta.label}
                  </span>
                  <span className="lib-source-chip">
                    <SourceBadge item={item} />
                  </span>
                </span>
                <span className="lib-card-body">
                  <span className="lib-card-title">{item.title}</span>
                  <span className="lib-card-meta">{item.creator}</span>
                  <span className="lib-card-source">{item.platform}</span>
                  <span className="lib-card-foot">
                    {isPending(item) || item.status === 'failed' || item.status === 'quota' ? <StatusBadge item={item} /> : <LocationBadge item={item} />}
                    {item.location === 'device' && <OfflineBadge />}
                    {item.durationSeconds ? <span className="lib-dim">{formatDuration(item.durationSeconds)}</span> : null}
                    {item.sizeBytes ? <span className="lib-dim">{formatBytes(item.sizeBytes)}</span> : null}
                  </span>
                </span>
              </button>
            );
          })}
        </div>
      )}

      {selected && (
        <ItemDialog
          item={selected}
          close={() => setSelected(null)}
          onRemove={() => {
            removeItem(selected.id);
            setSelected(null);
            notify('Removed from your library');
          }}
          onMove={(collectionId) => {
            void moveToCollection(selected, collectionId).then(() => {
              setSelected(null);
              notify(collectionId ? 'Moved to collection' : 'Removed from collection');
            }).catch(() => notify('Could not move this item.'));
          }}
        />
      )}
    </>
  );
}

function ItemDialog({ item, close, onRemove, onMove }: { item: SavedItem; close: () => void; onRemove: () => void; onMove: (collectionId: number | null) => void }) {
  const notify = useContext(ToastContext);
  const ref = useRef<HTMLDialogElement>(null);
  const meta = KIND_META[item.kind];

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    const previous = document.activeElement as HTMLElement | null;
    dialog.showModal();
    return () => {
      dialog.close();
      previous?.focus();
    };
  }, []);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(item.url);
      notify('Source link copied');
    } catch {
      notify('Select the link and copy it manually.');
    }
  };

  return (
    <dialog
      ref={ref}
      className="item-dialog"
      aria-labelledby="item-title"
      onCancel={(event) => {
        event.preventDefault();
        close();
      }}
      onClick={(event) => {
        if (event.target === event.currentTarget) close();
      }}
    >
      <div className="dialog-header">
        <span className="lib-kind">
          <meta.Icon size={12} /> {meta.label}
        </span>
        <button className="icon-button" aria-label="Close item" onClick={close}>
          <X size={20} />
        </button>
      </div>

      <h2 id="item-title">{item.title}</h2>
      <p className="item-meta">
        {item.creator} · {item.platform} · saved {new Date(item.savedAt).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' })}
      </p>

      <div className="item-badges">
        <SourceBadge item={item} verbose />
        <LocationBadge item={item} />
        {item.location === 'device' && <OfflineBadge />}
        {item.collection && <span className="badge-loc badge-collection">{item.collection}</span>}
        {item.durationSeconds ? <span className="badge-loc">{formatDuration(item.durationSeconds)}</span> : null}
        {item.sizeBytes ? <span className="badge-loc">{formatBytes(item.sizeBytes)}</span> : null}
      </div>

      {item.location === 'device' && (
        <p className="item-note">
          <Smartphone size={14} /> The video file lives on this device and plays without internet. Details, transcript, and credit stay in your
          library.
        </p>
      )}
      {(item.status === 'link_only' || item.status === 'failed' || item.status === 'quota') && item.reason && (
        <p className="item-note warn">
          <Link2 size={14} /> {item.reason}
        </p>
      )}

      {item.transcript && (
        <section className="transcript-box" aria-label={item.kind === 'video' || item.kind === 'audio' ? 'Transcript' : 'Readable text'}>
          <h3>{item.kind === 'video' || item.kind === 'audio' ? 'Transcript' : 'Readable text'}</h3>
          <p>{item.transcript}</p>
          <p className="muted transcript-note">Searchable from anywhere — this text is kept in your library even when the file is not.</p>
        </section>
      )}
      {!item.transcript && item.excerpt && (
        <section className="transcript-box" aria-label="Excerpt">
          <h3>Excerpt</h3>
          <p>{item.excerpt}</p>
        </section>
      )}
      {!item.transcript && !item.excerpt && item.kind === 'video' && (
        <section className="transcript-box" aria-label="Transcript">
          <h3>Transcript</h3>
          <p className="muted">Generated when the ingestion service is connected. Until then this item is searchable by title and source.</p>
        </section>
      )}

      <dl className="provenance">
        <div>
          <dt>Source</dt>
          <dd>
            <a href={item.url} target="_blank" rel="noreferrer noopener">
              {item.url.replace(/^https?:\/\//, '').slice(0, 64)}
            </a>
          </dd>
        </div>
        <div>
          <dt>Platform</dt>
          <dd>{item.platform}</dd>
        </div>
        <div>
          <dt>Creator</dt>
          <dd>{item.creator}</dd>
        </div>
        <div>
          <dt>Collection</dt>
          <dd>
            <CollectionPicker item={item} onMove={onMove} />
          </dd>
        </div>
        <div>
          <dt>Data source</dt>
          <dd>
            {SOURCE_TYPE_LABEL[item.sourceType]} — {SOURCE_TYPE_HINT[item.sourceType]}
          </dd>
        </div>
        <div>
          <dt>Status</dt>
          <dd>
            {item.status === 'ready'
              ? 'Saved'
              : item.status === 'link_only'
                ? 'Link saved (credit intact)'
                : item.status === 'failed'
                  ? 'Could not read this link'
                  : item.status === 'quota'
                    ? 'Saved; file not kept (storage full)'
                    : STATUS_LABEL[item.status] ?? 'Saving'}
          </dd>
        </div>
      </dl>

      <div className="item-actions">
        <a className="button secondary small" href={item.url} target="_blank" rel="noreferrer noopener">
          <ExternalLink size={15} /> Open source
        </a>
        <button className="button ghost small" onClick={copy}>
          <Copy size={15} /> Copy link
        </button>
        <a
          className="button ghost small"
          href={whatsappHref(item)}
          target="_blank"
          rel="noreferrer noopener"
          onClick={() => notify('Opening WhatsApp with a credited link')}
        >
          <Share2 size={15} /> Share to WhatsApp
        </a>
        <button
          className="button ghost small"
          aria-disabled
          title="Publishing arrives in the sharing phase"
          onClick={() => notify('Publishing with credit arrives in the sharing phase.')}
        >
          <Lock size={15} /> Publish with credit
        </button>
        <button className="button ghost small danger" onClick={onRemove}>
          <Trash2 size={15} /> Remove
        </button>
      </div>
    </dialog>
  );
}

/* ------------------------------ Downloader ------------------------------- */

type Phase = 'idle' | 'probing' | 'transferring';

const STEPS: Array<{ key: Phase; label: string }> = [
  { key: 'probing', label: 'Read the link and its metadata' },
  { key: 'transferring', label: 'Fetch the file or record what the source allows' },
  { key: 'idle', label: 'File it in your library with its credit' },
];

export function DownloaderPage() {
  const notify = useContext(ToastContext);
  const [url, setUrl] = useState('');
  const [phase, setPhase] = useState<Phase>('idle');
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const items = useLibrary();
  const [resultId, setResultId] = useState<string | null>(null);
  const [recentIds, setRecentIds] = useState<string[]>([]);
  const result = items.find((item) => item.id === resultId) ?? null;
  const recent = recentIds.map((id) => items.find((item) => item.id === id)).filter((item): item is SavedItem => !!item);
  const [persisted, setPersisted] = useState<boolean | null>(null);
  const busy = phase !== 'idle';

  useEffect(() => {
    let alive = true;
    void devicePersisted().then((value) => alive && setPersisted(value));
    return () => {
      alive = false;
    };
  }, []);

  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    if (!url.trim() || busy) return;
    setError('');
    setResultId(null);
    setPhase('probing');
    try {
      const { item, duplicate } = await saveLink(url, (update) => {
        setPhase(update.phase === 'done' ? 'idle' : update.phase);
        setMessage(update.message);
      });
      setPhase('idle');
      setMessage('');
      setUrl('');
      setResultId(item.id);
      setRecentIds((ids) => [item.id, ...ids.filter((id) => id !== item.id)].slice(0, 3));
      notify(
        duplicate
          ? 'Already in your library'
          : isPending(item)
            ? 'Saved. Reading the link now.'
            : item.status === 'ready'
              ? 'Saved to your library'
              : item.status === 'failed'
                ? 'Saved, but the link could not be read'
                : 'Saved as a credited link',
      );
    } catch (caught) {
      setPhase('idle');
      setMessage('');
      setError(caught instanceof Error ? caught.message : 'That link could not be saved.');
    }
  };

  const askPersistent = async () => {
    const granted = await keepOnDevice();
    setPersisted(granted);
    notify(granted ? 'Files will be kept on this device' : 'The browser declined persistent storage');
  };

  return (
    <>
      <PageHeading title="Downloader" eyebrow="Save anything" subtitle="Paste a link. If the source allows it, the file is fetched; if it does not, the item is kept as a credited link." />

      <form className="downloader" onSubmit={submit} noValidate>
        <label className="url-field">
          <Link2 size={18} />
          <input
            type="url"
            value={url}
            onChange={(event) => {
              setUrl(event.target.value);
              setError('');
            }}
            placeholder="https://www.youtube.com/watch?v=…"
            aria-label="Link to save"
            aria-invalid={error ? 'true' : undefined}
            disabled={busy}
          />
          <button className="button primary small" type="submit" disabled={busy || !url.trim()}>
            {busy ? <Loader2 className="spin" size={16} /> : <Download size={16} />}
            {busy ? 'Fetching…' : 'Fetch'}
          </button>
        </label>
        {error && (
          <p className="form-error" role="alert">
            {error}
          </p>
        )}
        <p className="downloader-hint muted">
          YouTube · TikTok · podcasts · PDFs · articles · images. Video is saved to this device; everything else and the credit stay in your library.
        </p>
      </form>

      <ol className="probe-steps" aria-live="polite">
        {STEPS.map((step, index) => {
          const active = busy && ((phase === 'probing' && index === 0) || (phase === 'transferring' && index === 1));
          const done = busy ? index < (phase === 'transferring' ? 1 : 0) : !!result;
          return (
            <li key={step.label} className={`probe-step${active ? ' active' : ''}${done ? ' done' : ''}`}>
              <span className="probe-index">{done ? '✓' : index + 1}</span>
              {step.label}
              {active && <Loader2 className="spin" size={14} />}
            </li>
          );
        })}
      </ol>
      {message && <p className="probe-message muted">{message}</p>}

      {result && (
        <section className={`result-card result-${result.status}`} aria-label="Saved item">
          <div className="result-head">
            <span className="lib-kind">
              {React.createElement(KIND_META[result.kind].Icon, { size: 12 })} {KIND_META[result.kind].label}
            </span>
            <SourceBadge item={result} verbose />
            <LocationBadge item={result} />
            {result.location === 'device' && <OfflineBadge />}
          </div>
          <h2>{result.title}</h2>
          <p className="item-meta">
            {result.platform} · {result.creator}
          </p>
          {result.reason && <p className="item-note warn"><Link2 size={14} /> {result.reason}</p>}
          <dl className="provenance">
            <div>
              <dt>Source</dt>
              <dd>{result.url.replace(/^https?:\/\//, '').slice(0, 64)}</dd>
            </div>
            <div>
              <dt>Credit</dt>
              <dd>Attached automatically — source and creator travel with the item.</dd>
            </div>
          </dl>
          <div className="item-actions">
            <Link className="button primary small" href="/library">
              <Library size={15} /> Open in library
            </Link>
            <a
              className="button ghost small"
              href={whatsappHref(result)}
              target="_blank"
              rel="noreferrer noopener"
              onClick={() => notify('Opening WhatsApp with a credited link')}
            >
              <Share2 size={15} /> Share to WhatsApp
            </a>
            <button className="button ghost small" onClick={() => setResultId(null)}>
              Fetch another
            </button>
          </div>
        </section>
      )}

      {recent.length > 0 && (
        <section className="recent-saves" aria-label="Recent saves">
          <h2>Recent saves</h2>
          <ul>
            {recent.map((item) => (
              <li key={item.id}>
                <Link href="/library">
                  <span className="recent-title">{item.title}</span>
                  <span className="lib-dim">{item.platform}</span>
                  <LocationBadge item={item} />
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}

      <section className="device-note" aria-label="Device storage">
        <div>
          <h2>
            <Smartphone size={16} /> Device storage
          </h2>
          <p className="muted">
            Videos live on this device. Keep them safe by allowing persistent storage — otherwise the browser may clear them under pressure.
          </p>
        </div>
        <button className="button secondary small" onClick={askPersistent} disabled={persisted === true}>
          <HardDrive size={15} /> {persisted === true ? 'Kept on this device' : persisted === false ? 'Allow persistent storage' : 'Checking…'}
        </button>
      </section>
    </>
  );
}

/* -------------------------- Save from the feed --------------------------- */

export function SaveToLibrary({ post }: { post: Post }) {
  const notify = useContext(ToastContext);
  const { user } = useContext(AuthContext);
  const items = useLibrary();
  const saved = isPostSaved(items, post.id);

  return (
    <button
      className={`button ghost small${saved ? ' saved' : ''}`}
      aria-pressed={saved}
      onClick={async () => {
        if (!user) {
          notify('Sign in to save to your library.');
          return;
        }
        try {
          const { duplicate } = await savePost(post);
          notify(duplicate ? 'Already in your library' : 'Saved to your library');
        } catch (caught) {
          notify(caught instanceof Error ? caught.message : 'That post could not be saved.');
        }
      }}
    >
      <Bookmark size={15} fill={saved ? 'currentColor' : 'none'} /> {saved ? 'Saved' : 'Save'}
    </button>
  );
}

