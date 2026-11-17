import { useEffect, useState } from 'react';

export type Author = {
  handle: string;
  name: string;
  bio: string;
  stats: string | null;
  verified: boolean;
  avatar: string | null;
  cover: string | null;
  location: string | null;
  followers: number;
  /** True when the signed-in user follows this creator. */
  following?: boolean;
};

export type PostSource = {
  id: string;
  handle: string;
  body: string;
  media: string;
  author?: Author;
};

export type Post = {
  id: string;
  handle: string;
  date: string;
  category: string | null;
  body: string;
  kind: 'text' | 'image' | 'audio' | 'video';
  title: string | null;
  tags: string[];
  media: string | null;
  poster: string | null;
  likes: number;
  comments: number;
  reposts: number;
  source: PostSource | null;
  author: Author;
  /** True when the signed-in user liked this post. */
  liked?: boolean;
};

export type SaveStatus = 'queued' | 'fetching' | 'ready' | 'failed' | 'quota';

/** A library item as the API returns it (see SavedItemController::shape). */
export type SaveRecord = {
  id: number;
  url: string;
  title: string;
  creator: string | null;
  platform: string | null;
  kind: string;
  sourceType: 'captured' | 'provided' | 'link';
  status: SaveStatus;
  failureReason: string | null;
  durationSeconds: number | null;
  sizeBytes: number | null;
  collection: string | null;
  collectionId: number | null;
  thumbnail: string | null;
  excerpt: string | null;
  transcript: string | null;
  transcriptLanguage: string | null;
  bodyText: string | null;
  /** 'staged': the server still holds the file for this device. 'delivered': a device confirmed it. */
  mediaState: 'staged' | 'delivered' | 'cloud' | null;
  note: string | null;
  postId: string | null;
  savedAt: string | null;
};

export type NewSave = {
  url: string;
  title: string;
  kind: string;
  source_type: SaveRecord['sourceType'];
  creator?: string;
  platform?: string;
  collection?: string;
  excerpt?: string;
  post_id?: string;
};

export type CollectionRecord = { id: number; name: string; itemCount: number };
export type Category = { name: string; image: string };
export type TrendingTag = { tag: string; count: string };
export type User = { id: number; name: string; email: string };
export type Session = { token: string; user: User };
export type PostComment = {
  id: number;
  post_id: string;
  body: string;
  created_at: string;
  author: { id: number; name: string };
};
export type NewPost = {
  body: string;
  kind: Post['kind'];
  category?: string;
  title?: string;
  tags?: string[];
  media?: string;
  poster?: string;
};

/** Thrown for transport failures and non-2xx API responses. */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly status?: number,
    /** Field-level messages from a 422 validation failure. */
    readonly fields?: Record<string, string>,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

const BASE_URL = (import.meta.env.VITE_API_URL ?? 'http://127.0.0.1:8000/api').replace(/\/+$/, '');
const TOKEN_KEY = 'sauti-token';
const SIGNED_OUT_EVENT = 'sauti:signed-out';

/** Bearer token storage, shared by every request. */
export const tokenStore = {
  get: (): string | null => {
    try {
      return localStorage.getItem(TOKEN_KEY);
    } catch {
      return null;
    }
  },
  set: (token: string | null): void => {
    try {
      if (token) localStorage.setItem(TOKEN_KEY, token);
      else localStorage.removeItem(TOKEN_KEY);
    } catch {
      /* storage unavailable — the session simply will not persist */
    }
  },
};

const flattenErrors = (errors: unknown): Record<string, string> => {
  const flat: Record<string, string> = {};

  if (errors && typeof errors === 'object') {
    for (const [field, messages] of Object.entries(errors as Record<string, unknown>)) {
      if (Array.isArray(messages) && typeof messages[0] === 'string') flat[field] = messages[0];
    }
  }

  return flat;
};

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
  const headers = new Headers(init.headers);
  const token = tokenStore.get();

  headers.set('Accept', 'application/json');
  if (token) headers.set('Authorization', `Bearer ${token}`);
  // FormData bodies must keep their own multipart boundary.
  if (typeof init.body === 'string') headers.set('Content-Type', 'application/json');

  let response: Response;

  try {
    response = await fetch(`${BASE_URL}${path}`, { ...init, headers });
  } catch {
    throw new ApiError(`The Madini API could not be reached at ${BASE_URL}. Check that it is running, then try again.`);
  }

  if (response.status === 401) {
    tokenStore.set(null);
    window.dispatchEvent(new Event(SIGNED_OUT_EVENT));
    throw new ApiError('Your session has expired. Sign in again.', 401);
  }

  if (response.status === 404) {
    throw new ApiError('Not found.', 404);
  }

  if (response.status === 422) {
    const body = (await response.json().catch(() => null)) as { message?: string; errors?: unknown } | null;
    throw new ApiError(body?.message ?? 'Check the form and try again.', 422, flattenErrors(body?.errors));
  }

  if (!response.ok) {
    throw new ApiError(`The Madini API responded with ${response.status}.`, response.status);
  }

  return (await response.json()) as T;
}

const query = (params: Record<string, string | undefined>) => {
  const search = new URLSearchParams();

  for (const [key, value] of Object.entries(params)) {
    if (value) search.set(key, value);
  }

  const string = search.toString();

  return string ? `?${string}` : '';
};

export const api = {
  posts: (params: { category?: string; q?: string } = {}) => request<Post[]>(`/posts${query(params)}`),
  post: (id: string) => request<Post>(`/posts/${encodeURIComponent(id)}`),
  authors: () => request<Author[]>('/authors'),
  author: (handle: string) => request<Author>(`/authors/${encodeURIComponent(handle)}`),
  authorPosts: (handle: string) => request<Post[]>(`/authors/${encodeURIComponent(handle)}/posts`),
  categories: () => request<Category[]>('/categories'),
  trending: () => request<TrendingTag[]>('/trending'),
  register: (input: { name: string; email: string; password: string; password_confirmation: string }) =>
    request<Session>('/register', { method: 'POST', body: JSON.stringify(input) }),
  login: (input: { email: string; password: string }) =>
    request<Session>('/login', { method: 'POST', body: JSON.stringify(input) }),
  logout: () => request<{ message: string }>('/logout', { method: 'POST' }),
  me: () => request<{ user: User }>('/user'),
  like: (id: string) =>
    request<{ liked: boolean; likes: number }>(`/posts/${encodeURIComponent(id)}/like`, { method: 'POST' }),
  unlike: (id: string) =>
    request<{ liked: boolean; likes: number }>(`/posts/${encodeURIComponent(id)}/like`, { method: 'DELETE' }),
  follow: (handle: string) =>
    request<{ following: boolean; followers: number }>(`/authors/${encodeURIComponent(handle)}/follow`, { method: 'POST' }),
  unfollow: (handle: string) =>
    request<{ following: boolean; followers: number }>(`/authors/${encodeURIComponent(handle)}/follow`, { method: 'DELETE' }),
  comments: (postId: string) => request<PostComment[]>(`/posts/${encodeURIComponent(postId)}/comments`),
  createComment: (postId: string, body: string) =>
    request<{ comment: PostComment; comments: number }>(`/posts/${encodeURIComponent(postId)}/comments`, {
      method: 'POST',
      body: JSON.stringify({ body }),
    }),
  deleteComment: (id: number) =>
    request<{ deleted: boolean; comments: number }>(`/comments/${id}`, { method: 'DELETE' }),
  createPost: (input: NewPost) => request<Post>('/posts', { method: 'POST', body: JSON.stringify(input) }),
  saves: () => request<{ items: SaveRecord[] }>('/saves'),
  saveUsage: () => request<{ used: number; limit: number; remaining: number }>('/saves/usage'),
  savesSearch: (q: string) => request<{ items: SaveRecord[]; query: string }>(`/saves/search?q=${encodeURIComponent(q)}`),
  collections: () => request<{ collections: CollectionRecord[] }>('/collections'),
  createCollection: (name: string) => request<{ collection: CollectionRecord }>('/collections', { method: 'POST', body: JSON.stringify({ name }) }),
  renameCollection: (id: number, name: string) => request<{ collection: CollectionRecord }>(`/collections/${id}`, { method: 'PUT', body: JSON.stringify({ name }) }),
  deleteCollection: (id: number) => request<{ deleted: boolean }>(`/collections/${id}`, { method: 'DELETE' }),
  moveSave: (id: number, collectionId: number | null) => request<{ item: SaveRecord }>(`/saves/${id}`, { method: 'PUT', body: JSON.stringify({ collection_id: collectionId }) }),
  confirmSaveMedia: (id: number, bytes: number) =>
    request<{ delivered: boolean; alreadyConfirmed: boolean }>(`/saves/${id}/media/received`, {
      method: 'POST',
      body: JSON.stringify({ bytes }),
    }),
  createSave: (input: NewSave) =>
    request<{ item: SaveRecord; duplicate: boolean }>('/saves', { method: 'POST', body: JSON.stringify(input) }),
  deleteSave: (id: number) => request<{ removed: boolean }>(`/saves/${id}`, { method: 'DELETE' }),
  upload: (file: File, kind: 'image' | 'audio' | 'video') => {
    const form = new FormData();
    form.append('kind', kind);
    form.append('file', file);

    return request<{ url: string; kind: string; mime: string; bytes: number }>('/uploads', {
      method: 'POST',
      body: form,
    });
  },
};

/** The staged video as a stream, for writing to this device. Signed in as the owner only. */
export async function downloadSaveMedia(id: number): Promise<Response> {
  const headers = new Headers({ Accept: 'video/mp4' });
  const token = tokenStore.get();
  if (token) headers.set('Authorization', `Bearer ${token}`);

  let response: Response;
  try {
    response = await fetch(`${BASE_URL}/saves/${id}/media`, { headers });
  } catch {
    throw new ApiError('The video could not be downloaded. Check your connection and try again.');
  }

  if (response.status === 410) throw new ApiError('This video is no longer waiting on the server.', 410);
  if (!response.ok || !response.body) throw new ApiError('The video could not be downloaded.', response.status);

  return response;
}

/** Dispatched by the client whenever a request fails with 401. */
export const onSignedOut = (handler: () => void): (() => void) => {
  window.addEventListener(SIGNED_OUT_EVENT, handler);

  return () => window.removeEventListener(SIGNED_OUT_EVENT, handler);
};

type Resource<T> = {
  data: T | null;
  error: ApiError | null;
  loading: boolean;
  reload: () => void;
};

/**
 * Load a value from the API whenever `deps` change. `reload()` re-runs the
 * loader after a failure. Results from a superseded request are discarded.
 */
export function useResource<T>(loader: () => Promise<T>, deps: readonly unknown[]): Resource<T> {
  const [state, setState] = useState<{ data: T | null; error: ApiError | null; loading: boolean }>({
    data: null,
    error: null,
    loading: true,
  });
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let alive = true;

    setState((current) => ({ ...current, loading: true, error: null }));

    loader().then(
      (data) => alive && setState({ data, error: null, loading: false }),
      (error: unknown) =>
        alive &&
        setState({
          data: null,
          error: error instanceof ApiError ? error : new ApiError('Something went wrong while loading this page.'),
          loading: false,
        }),
    );

    return () => {
      alive = false;
    };
    // The caller owns the dependency list; `attempt` only drives retries.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, attempt]);

  return { ...state, reload: () => setAttempt((value) => value + 1) };
}
