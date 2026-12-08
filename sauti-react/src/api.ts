// Madini API client.
// Dev: Vite proxies /api -> http://127.0.0.1:8000 (see vite.config.ts).
// Production: set VITE_API_URL to the absolute API root, e.g. https://api.example.com/api
const BASE = (import.meta.env.VITE_API_URL ?? '/api').replace(/\/+$/, '');
const TOKEN_KEY = 'sauti-token';
const USER_KEY = 'sauti-user';

export class ApiError extends Error {
  constructor(public status: number, message: string, public fields: Record<string, string> = {}) {
    super(message);
    this.name = 'ApiError';
  }
}

export function getToken(): string | null {
  try { return localStorage.getItem(TOKEN_KEY); } catch { return null; }
}
export function setSession(token: string, user: User): void {
  try {
    localStorage.setItem(TOKEN_KEY, token);
    localStorage.setItem(USER_KEY, JSON.stringify(user));
  } catch { /* storage unavailable */ }
}
export function getSessionUser(): User | null {
  try {
    const raw = localStorage.getItem(USER_KEY);
    return raw ? JSON.parse(raw) as User : null;
  } catch { return null; }
}
export function clearSession(): void {
  try {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
  } catch { /* storage unavailable */ }
  window.dispatchEvent(new CustomEvent('sauti:signed-out'));
}

async function request<T>(path: string, init: RequestInit = {}, binary = false): Promise<T> {
  const headers = new Headers(init.headers);
  headers.set('Accept', 'application/json');
  const token = getToken();
  if (token) headers.set('Authorization', `Bearer ${token}`);
  if (init.body && typeof init.body === 'string' && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }

  let res: Response;
  try {
    res = await fetch(`${BASE}${path}`, { ...init, headers });
  } catch {
    throw new ApiError(0, 'Cannot reach the Madini API. Is the backend running?');
  }

  if (res.status === 401) {
    clearSession();
    throw new ApiError(401, 'Sign in to see your library.');
  }

  if (binary && res.ok) return await res.blob() as T;
  const text = await res.text();
  let data: unknown = null;
  if (text) {
    try { data = JSON.parse(text); } catch { data = text; }
  }

  if (!res.ok) {
    const obj = (data && typeof data === 'object' ? data : {}) as Record<string, unknown>;
    const fields: Record<string, string> = {};
    const rawErrors = obj.errors;
    if (rawErrors && typeof rawErrors === 'object') {
      for (const [k, v] of Object.entries(rawErrors as Record<string, unknown>)) {
        if (Array.isArray(v)) fields[k] = String(v[0]);
      }
    }
    const message = typeof obj.message === 'string' ? obj.message
      : res.status === 404 ? 'Not found.'
      : res.status === 422 ? 'Please check the fields and try again.'
      : `Request failed (${res.status}).`;
    throw new ApiError(res.status, message, fields);
  }
  return data as T;
}

const get = <T>(p: string) => request<T>(p);
const post = <T>(p: string, body?: unknown) =>
  request<T>(p, { method: 'POST', body: body === undefined ? undefined : JSON.stringify(body) });
const put = <T>(p: string, body?: unknown) =>
  request<T>(p, { method: 'PUT', body: body === undefined ? undefined : JSON.stringify(body) });
const del = <T>(p: string) => request<T>(p, { method: 'DELETE' });

// ---------- Types ----------
export interface User { id: number | string; name: string; email: string; is_admin?: boolean }
export interface Session { token: string; user: User }

export type SaveStatus = 'queued' | 'fetching' | 'ready' | 'link_only' | 'failed' | 'quota';
export type SaveKind = 'video' | 'audio' | 'article' | 'pdf' | 'document' | 'image' | 'post' | 'link';

export interface SaveRecord {
  id: number | string;
  url: string;
  title: string;
  creator: string | null;
  platform: string | null;
  kind: SaveKind;
  status: SaveStatus;
  failureReason: string | null;
  quality: string | null;
  license: string | null;
  attribution: string | null;
  provenanceVerified: boolean | null;
  capturedAt: string | null;
  sourceMissingAt: string | null;
  tags: string[];
  subject: string | null;
  readingMode: string | null;
  readerUrl: string | null;
  durationSeconds: number | null;
  sizeBytes: number | null;
  mediaState: 'cloud' | 'delivered' | 'staged' | null;
  collection: string | null;
  collectionId: number | null;
  thumbnail: string | null;
  excerpt: string | null;
  transcript: string | null;
  transcriptLanguage: string | null;
  bodyText: string | null;
  note: string | null;
  postId: string | null;
  savedAt: string | null;
  snippet?: string;
  matches?: Array<{ seconds: number; text: string }>;
}

export interface NewSave {
  url: string;
  title: string;
  kind: SaveKind;
  source_type: 'captured' | 'provided' | 'link';
  tags?: string[];
  collection?: string;
  collection_id?: number;
  post_id?: string;
  quality?: string;
}

export interface CollectionRecord { id: number; name: string; itemCount: number }
export interface TagRecord { id: number; name: string; itemCount: number }
export interface Usage { used: number; limit: number; remaining: number; deliveredBytes?: number }

export interface Author {
  handle: string; name: string; bio: string | null; stats: string | null;
  verified: boolean; avatar: string | null; cover: string | null;
  location: string | null; followers: number; following?: boolean;
}
export interface PostSource { id: string; handle: string; body: string; media: string | null; author: Author | null }
export interface Post {
  id: string; handle: string; date: string; category: string | null; body: string;
  kind: 'text' | 'image' | 'audio' | 'video'; title: string | null;
  tags: string[] | null; media: string | null; poster: string | null;
  likes: number; comments: number; reposts: number;
  source: PostSource | null; author?: Author | null; liked?: boolean;
}
export interface PostComment { id: number; post_id: string; body: string; created_at: string; author: { id: number; name: string } }
export interface Category { name: string; image: string | null }
export interface TrendingTag { tag: string; count: string }

export interface Publication {
  id: number; kind: string; title: string; note: string | null;
  sourceUrl: string | null; platform: string | null; creator: string | null;
  license: string | null; sharePolicy: string; thumbnail: string | null;
  originalPublicationId: number | null; owner: string | null; createdAt: string;
}

export interface SubjectChild {
  id: number; name: string; slug: string; description: string | null;
  icon: string | null; shelfCount: number; itemCount: number;
}
export interface Subject { id: number; name: string; slug: string; description: string | null; icon: string | null; subjects?: SubjectChild[] }

export interface LearningPath {
  id: number; title: string; description: string | null; subject: string | null;
  level: string | null; cover: string | null; visibility: string; license: string | null;
  estimatedMinutes: number | null; owner: string | null; ownerId: number | null;
  communityId: number | null; lessonCount: number; enrollmentCount: number; createdAt: string;
}
export interface Enrollment {
  id: number; status: string; path: LearningPath; totalLessons: number;
  completedLessons: number; percent: number; nextLesson: unknown | null;
}

export interface Community {
  id: number; name: string; description: string | null;
  category: string | null; postCount: number;
  visibility: 'approval' | 'invite_only';
  memberCount: number;
  membership: 'invited' | 'requested' | 'member' | 'removed' | null;
}
export interface CommunityCategory { id: number; name: string; description: string | null; communityCount: number }

// ---------- Endpoints ----------
export const api = {
  // public
  health: () => get<{ status: string; database: string }>('/health'),

  // auth
  register: (name: string, email: string, password: string) =>
    post<Session>('/register', { name, email, password, password_confirmation: password }),
  login: (email: string, password: string) => post<Session>('/login', { email, password }),
  // Passwordless email-code sign-in.
  requestEmailCode: (email: string) =>
    post<{ sent: boolean; expiresInMinutes: number; devCode: string | null }>('/auth/email-code', { email }),
  verifyEmailCode: (email: string, code: string) =>
    post<Session>('/auth/email-code/verify', { email, code }),
  oauthProviders: () =>
    get<{ providers: Record<'google' | 'apple' | 'microsoft', boolean> }>('/auth/providers'),
  oauthStartUrl: (provider: 'google' | 'apple' | 'microsoft') => `${BASE}/auth/${provider}`,
  logout: () => post<{ message: string }>('/logout'),
  me: () => get<{ user: User }>('/user'),
  deleteAccount: () => del<{ deleted: boolean }>('/user'),

  // library
  saves: (params?: { kind?: string; status?: string; collection_id?: number; page?: number; per_page?: number }) => {
    const qs = new URLSearchParams();
    if (params?.kind) qs.set('kind', params.kind);
    if (params?.status) qs.set('status', params.status);
    if (params?.collection_id) qs.set('collection_id', String(params.collection_id));
    if (params?.page) qs.set('page', String(params.page));
    if (params?.per_page) qs.set('per_page', String(params.per_page));
    const q = qs.toString();
    return get<{ items: SaveRecord[]; total?: number; page?: number; perPage?: number }>(`/saves${q ? `?${q}` : ''}`);
  },
  save: (id: number | string) => get<{ item: SaveRecord }>(`/saves/${id}`),
  retrySave: (id: number | string) => post<{ item: SaveRecord }>(`/saves/${id}/retry`),
  previewSave: (url: string) => post<{ title: string; kind: SaveKind; creator: string | null; platform: string | null; thumbnail: string | null }>('/saves/preview', { url }),
  saveUsage: () => get<Usage>('/saves/usage'),
  savesSearch: (q: string, filters: { collection_id?: number; kind?: string; status?: string }) => {
    const params = new URLSearchParams({ q });
    for (const [name, value] of Object.entries(filters)) {
      if (value !== undefined) params.set(name, String(value));
    }
    return get<{ items: SaveRecord[]; total?: number }>(`/saves/search?${params}`);
  },
  savePost: (postId: string) => post<{ item: SaveRecord; duplicate: boolean }>('/saves', { post_id: postId }),
  savedMedia: (id: number | string) => request<Blob>(`/saves/${id}/media`, {}, true),
  createSave: (payload: NewSave) => post<{ item: SaveRecord; duplicate: boolean }>('/saves', payload),
  updateSave: (id: number | string, collection_id: number | null) =>
    put<{ item: SaveRecord }>(`/saves/${id}`, { collection_id }),
  deleteSave: (id: number | string) => del<{ removed: boolean }>(`/saves/${id}`),
  openSave: (id: number | string) => post<{ opened: boolean }>(`/saves/${id}/open`),
  saveSummary: (id: number | string) =>
    get<{ enabled: boolean; summary: string | null; message?: string }>(`/saves/${id}/summary`),
  toggleSummaries: (enabled: boolean) => put<{ enabled: boolean }>('/settings/summaries', { enabled }),

  // collections & tags
  collections: () => get<{ collections: CollectionRecord[] }>('/collections'),
  createCollection: (name: string) => post<{ collection: CollectionRecord }>('/collections', { name }),
  renameCollection: (id: number, name: string) => put<{ collection: CollectionRecord }>(`/collections/${id}`, { name }),
  deleteCollection: (id: number) => del<{ deleted: boolean }>(`/collections/${id}`),
  tags: () => get<{ tags: TagRecord[] }>('/tags'),
  createTag: (name: string) => post<{ tag: { id: number; name: string } }>('/tags', { name }),
  deleteTag: (id: number) => del<{ deleted: boolean }>(`/tags/${id}`),
  syncTags: (id: number | string, tags: string[]) => put<{ item: SaveRecord }>(`/saves/${id}/tags`, { tags }),

  // social feed
  posts: (params?: { category?: string; q?: string; tag?: string }) => {
    const qs = new URLSearchParams();
    if (params?.category) qs.set('category', params.category);
    if (params?.q) qs.set('q', params.q);
    if (params?.tag) qs.set('tag', params.tag);
    return get<Post[]>(`/posts${qs.toString() ? `?${qs}` : ''}`);
  },
  post: (id: string) => get<Post>(`/posts/${id}`),
  createPost: (payload: { body: string; kind: 'text' | 'image' | 'audio' | 'video'; category?: string; title?: string; tags?: string[]; media?: string; poster?: string }) =>
    post<Post>('/posts', payload),
  comments: (postId: string) => get<PostComment[]>(`/posts/${postId}/comments`),
  createComment: (postId: string, body: string) =>
    post<{ comment: PostComment; comments: number }>(`/posts/${postId}/comments`, { body }),
  deleteComment: (id: number) => del<{ deleted: boolean; comments: number }>(`/comments/${id}`),
  like: (postId: string) => post<{ liked: boolean; likes: number }>(`/posts/${postId}/like`),
  unlike: (postId: string) => del<{ liked: boolean; likes: number }>(`/posts/${postId}/like`),
  authors: () => get<Author[]>('/authors'),
  author: (handle: string) => get<Author>(`/authors/${encodeURIComponent(handle)}`),
  authorPosts: (handle: string) => get<Post[]>(`/authors/${encodeURIComponent(handle)}/posts`),
  follow: (handle: string) => post<{ following: boolean; followers: number }>(`/authors/${encodeURIComponent(handle)}/follow`),
  unfollow: (handle: string) => del<{ following: boolean; followers: number }>(`/authors/${encodeURIComponent(handle)}/follow`),
  categories: () => get<Category[]>('/categories'),
  trending: () => get<TrendingTag[]>('/trending'),

  // publishing / feed-credit cards
  publications: () => get<{ publications: Publication[] }>('/publications'),
  publication: (id: number) => get<{ publication: Publication }>(`/publications/${id}`),
  publish: (payload: { saved_item_id?: number; collection_id?: number; learning_path_id?: number; note?: string; share_policy?: 'credit' | 'full' }) =>
    post<{ publication: Publication }>('/publish', payload),
  savePublication: (id: number) => post<{ item: SaveRecord; duplicate: boolean }>(`/publications/${id}/save`),
  resharePublication: (id: number, note?: string) =>
    post<{ publication: Publication }>(`/publications/${id}/reshare`, { note }),
  reportPublication: (id: number, reason: string) =>
    post<{ reported: boolean }>(`/publications/${id}/report`, { reason }),
  hidePublication: (id: number, reason: string) =>
    post<{ hidden: boolean }>(`/publications/${id}/hide`, { reason }),

  // subjects / catalog
  subjects: () => get<{ subjects: Subject[] }>('/subjects'),
  subject: (slug: string) => get<{ subject: Subject; paths: unknown[]; items: unknown[] }>(`/subjects/${encodeURIComponent(slug)}`),

  // learning shelves
  learnDashboard: () => get<{ learning: Enrollment[]; discover: LearningPath[]; owned: LearningPath[] }>('/learn'),
  learnDiscover: () => get<{ discover: LearningPath[] }>('/learn/discover'),
  learnRevisit: () => get<{ items: unknown[] }>('/learn/revisit'),
  learningPath: (id: number) => get<{ path: LearningPath & { lessons: unknown[]; isOwner: boolean; enrolled: boolean } }>(`/learn/${id}`),
  createLearningPath: (payload: { title: string; description?: string; subject?: string; level?: string; license?: string; estimated_minutes?: number }) =>
    post<{ path: LearningPath }>('/learn', payload),
  updateLearningPath: (id: number, payload: Record<string, unknown>) => put<{ path: LearningPath }>(`/learn/${id}`, payload),
  deleteLearningPath: (id: number) => del<{ deleted: boolean }>(`/learn/${id}`),
  addLesson: (id: number, itemId: string) => post(`/learn/${id}/items`, { saved_item_id: Number(itemId) }),
  moveLesson: (id: number, lessonId: number, position: number) => put(`/learn/${id}/items/${lessonId}`, { position }),
  enrollPath: (id: number) => post<{ enrollment: Enrollment }>(`/learn/${id}/enroll`),
  forkPath: (id: number) => post<{ path: LearningPath }>(`/learn/${id}/fork`),
  publishPath: (id: number, visibility: 'private' | 'community' | 'public', community_id?: number) =>
    post<{ path: LearningPath }>(`/learn/${id}/publish`, { visibility, community_id }),
  lessonProgress: (pathId: number, itemId: number, status: 'not_started' | 'in_progress' | 'completed') =>
    post<{ progress: string }>(`/learn/${pathId}/lessons/${itemId}/progress`, { status }),
  lessonNotes: (pathId: number, itemId: number) =>
    get<{ note: string | null }>(`/learn/${pathId}/lessons/${itemId}/notes`),
  saveLessonNote: (pathId: number, itemId: number, body: string) =>
    put<{ note: string }>(`/learn/${pathId}/lessons/${itemId}/notes`, { body }),
  nextLesson: (pathId: number) =>
    get<{ lesson: { id: number; position: number; instruction: string | null; item: unknown } | null }>(`/learn/${pathId}/next`),

  // communities
  communities: () => get<{ communities: Community[] }>('/communities'),
  myCommunities: () => get<{ communities: Community[] }>('/communities/mine'),
  communityCategories: () => get<{ categories: CommunityCategory[] }>('/community-categories'),
  community: (id: number) => get<{ community: Community }>(`/communities/${id}`),
  joinCommunity: (id: number, invite?: string) =>
    post<{ membership: { id: number; communityId: number; status: NonNullable<Community['membership']>; user: User } }>(`/communities/${id}/join`, { invite }),
  communityShelves: (id: number) => get<{ shelves: LearningPath[] }>(`/communities/${id}/shelves`),
  communityPosts: (id: number) => get<{ posts: unknown[] }>(`/communities/${id}/posts`),
  createCommunityPost: (id: number, body: string) =>
    post<{ post: { id: number } }>(`/communities/${id}/posts`, { body }),
  replyToCommunityPost: (communityId: number, postId: number, body: string) =>
    post<{ comment: { id: number; author: string; body: string } }>(`/communities/${communityId}/posts/${postId}/comments`, { body }),
  communityMembers: (id: number) =>
    get<{ members: Array<{ name: string }> }>(`/communities/${id}/members`),

  // exports / imports / telemetry
  createExport: () => post<{ export: { id: number; status: string } }>('/exports'),
  exportStatus: (id: number) => get<{ export: { id: number; status: string; downloadUrl: string | null; failureReason: string | null } }>(`/exports/${id}`),
  downloadExport: (id: number) => request<Blob>(`/exports/${id}/download`, {}, true),
  createImport: (items: Array<{ url: string; title: string; kind?: string; collection?: string }>) =>
    post<{ imported: number; skipped: number }>('/imports', { items }),
  telemetryCapture: (days = 30) => get<unknown>(`/telemetry/capture?days=${days}`),
  telemetryRetrieval: (days = 30) => get<unknown>(`/telemetry/retrieval?days=${days}`),
};

export function isSignedIn(): boolean { return !!getToken(); }
