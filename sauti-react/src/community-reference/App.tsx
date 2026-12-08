import { useMemo, useState, useEffect } from "react";
import { api, type Community } from '../api';

type IconName =
  | "home" | "compass" | "users" | "bookmark" | "plus" | "search" | "bell"
  | "chevron" | "arrowUp" | "arrowDown" | "message" | "share" | "more"
  | "image" | "link" | "close" | "menu" | "check" | "spark" | "book";

export function Icon({ name, size = 18 }: { name: IconName; size?: number }) {
  const paths: Record<IconName, React.ReactNode> = {
    home: <><path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9M9 20v-6h6v6"/></>,
    compass: <><circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5 5-2Z"/></>,
    users: <><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></>,
    bookmark: <path d="M6 3h12v18l-6-4-6 4V3Z"/>,
    plus: <path d="M12 5v14M5 12h14"/>,
    search: <><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></>,
    bell: <><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></>,
    chevron: <path d="m9 18 6-6-6-6"/>,
    arrowUp: <path d="m6 15 6-6 6 6"/>,
    arrowDown: <path d="m6 9 6 6 6-6"/>,
    message: <path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4v8Z"/>,
    share: <><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 10.5 6.8-4M8.6 13.5l6.8 4"/></>,
    more: <><circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/></>,
    image: <><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="1.5"/><path d="m21 15-5-5L5 20"/></>,
    link: <><path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1.1 1.1"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1.1 1.1"/></>,
    close: <path d="M18 6 6 18M6 6l12 12"/>,
    menu: <path d="M4 7h16M4 12h16M4 17h16"/>,
    check: <path d="m5 12 4 4L19 6"/>,
    spark: <path d="m12 3 1.6 4.4L18 9l-4.4 1.6L12 15l-1.6-4.4L6 9l4.4-1.6L12 3ZM5 17l.7 1.8L7.5 20l-1.8.7L5 22l-.7-1.3-1.8-.7 1.8-1.2L5 17Z"/>,
    book: <><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"/></>,
  };
  return <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{paths[name]}</svg>;
}

const communityColors = ['#287a69', '#6d5bd0', '#397e9d', '#a65f7c', '#986132', '#4b7c4e'];

function communityColor(id: number): string {
  return communityColors[id % communityColors.length];
}

function communityInitials(name: string): string {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0].toUpperCase()).join('');
}

function communityHandle(name: string): string {
  return `c/${name.toLowerCase().replace(/\s+/g, '')}`;
}

interface UiCommunity {
  id: number;
  name: string;
  handle: string;
  members: string;
  active: string;
  color: string;
  category: string;
  description: string;
  initials: string;
  membership: 'invited' | 'requested' | 'member' | 'removed' | null;
}

function mapCommunity(c: Community): UiCommunity {
  return {
    id: c.id,
    name: c.name,
    handle: communityHandle(c.name),
    members: c.memberCount.toLocaleString(),
    active: Math.max(1, Math.round(c.memberCount * 0.05)).toLocaleString(),
    color: communityColor(c.id),
    category: c.category ?? 'General',
    description: c.description ?? '',
    initials: communityInitials(c.name),
    membership: c.membership,
  };
}

type Post = {
  id: number;
  community: string;
  author: string;
  time: string;
  title: string;
  body: string;
  votes: number;
  comments: number;
  tag: string;
  saved: boolean;
  visual?: boolean;
  kind?: "article" | "poll" | "event" | "resource" | "gallery" | "note";
  source?: string;
  readTime?: string;
  pollOptions?: { label: string; percent: number }[];
  event?: { date: string; time: string; location: string };
  resource?: { format: string; size: string; license: string };
  note?: string;
};

interface UiPost {
  id: number;
  community: string;
  author: string;
  time: string;
  title: string;
  body: string;
  votes: number;
  comments: number;
  tag: string;
  saved: boolean;
  visual?: boolean;
  kind?: "article" | "poll" | "event" | "resource" | "gallery" | "note";
  source?: string;
  readTime?: string;
  pollOptions?: { label: string; percent: number }[];
  event?: { date: string; time: string; location: string };
  resource?: { format: string; size: string; license: string };
  note?: string;
}

function mapPost(p: any, communityName: string): UiPost {
  return {
    id: p.id ?? 0,
    community: communityName,
    author: p.author?.name ?? p.handle ?? 'Unknown',
    time: p.date ?? '—',
    title: p.title ?? '',
    body: p.body ?? '',
    votes: p.likes ?? 0,
    comments: p.comments ?? 0,
    tag: p.category ?? 'General',
    saved: p.liked ?? false,
    kind: p.kind === 'text' ? 'note' : p.kind,
  };
}

const initialPosts: Post[] = [];
const postDetails: Record<number, string[]> = {};

function CommunityMark({ community, small = false }: { community: UiCommunity; small?: boolean }) {
  return <div className={`community-mark ${small ? "small" : ""}`} style={{ background: community.color }}>{community.initials}</div>;
}

function App() {
  const [view, setView] = useState<"home" | "communities" | "saved" | "community" | "library" | "capture" | "feed" | "shelves">("communities");
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [uiCommunities, setUiCommunities] = useState<UiCommunity[]>([]);
  const [joinedIds, setJoinedIds] = useState<Set<number>>(new Set<number>());
  const [posts, setPosts] = useState<UiPost[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [sort, setSort] = useState("Best");
  const [query, setQuery] = useState("");
  const [composer, setComposer] = useState(false);
  const [selectedPost, setSelectedPost] = useState<UiPost | null>(null);
  const [notice, setNotice] = useState("");

  const selected = uiCommunities.find((c) => c.id === selectedId) ?? null;

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        setLoading(true);
        const data = await api.communities();
        if (!cancelled) {
          const mapped = data.communities.map(mapCommunity);
          setUiCommunities(mapped);
          const memberSet = new Set(mapped.filter((c) => c.membership === 'member').map((c) => c.id));
          setJoinedIds(memberSet);
        }
      } catch (err) {
        if (!cancelled) setError(err instanceof Error ? err.message : 'Failed to load communities.');
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, []);

  useEffect(() => {
    let cancelled = false;
    (async () => {
      try {
        setLoading(true);
        let data: any = null;
        if (view === 'community' && selectedId) {
          data = await api.communityPosts(selectedId);
        } else if (view === 'home' || view === 'saved') {
          data = await api.posts();
        }
        if (!cancelled) {
          const rawPosts: any[] = data?.posts ?? data ?? [];
          const communityMap = new Map(uiCommunities.map((c) => [c.id, c.name]));
          const mapped: UiPost[] = rawPosts.map((p: any) => mapPost(p, communityMap.get(p.communityId ?? selectedId ?? 0) ?? 'Community'));
          setPosts(mapped);
        }
      } catch (err) {
        if (!cancelled) setError(err instanceof Error ? err.message : 'Failed to load posts.');
      } finally {
        if (!cancelled) setLoading(false);
      }
    })();
    return () => { cancelled = true; };
  }, [view, selectedId, uiCommunities]);

  const visiblePosts = useMemo(() => {
    let list = view === "community" ? posts.filter((p) => p.community === (selected?.name ?? '')) : view === "saved" ? posts.filter((p) => p.saved) : posts;
    if (query.trim()) {
      const term = query.toLowerCase();
      list = list.filter((p) => `${p.title} ${p.body} ${p.author}`.toLowerCase().includes(term));
    }
    return [...list].sort((a, b) => sort === "New" ? a.id - b.id : b.votes - a.votes);
  }, [view, posts, selected, query, sort]);

  function navigate(next: typeof view, id?: number) {
    if (id !== undefined) setSelectedId(id);
    setView(next);
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  async function toggleJoin(id: number) {
    const currentlyJoined = joinedIds.has(id);
    try {
      if (currentlyJoined) {
        setJoinedIds((current) => { const next = new Set(current); next.delete(id); return next; });
      } else {
        const response = await api.joinCommunity(id);
        setJoinedIds((current) => { const next = new Set(current); next.add(response.membership.communityId); return next; });
        const data = await api.communities();
        setUiCommunities(data.communities.map(mapCommunity));
      }
    } catch (err) {
      setNotice(err instanceof Error ? err.message : 'Could not update membership.');
    }
  }

  function isJoined(id: number): boolean {
    return joinedIds.has(id);
  }

  function flash(message: string) {
    setNotice(message);
    window.setTimeout(() => setNotice(""), 2200);
  }

  if (loading) {
    return (
      <div className="flex min-h-screen bg-background">
        <div style={{ padding: "4rem 2rem", textAlign: "center", color: "var(--ink)" }}>
          Loading communities…
        </div>
      </div>
    );
  }

  if (error) {
    return (
      <div className="flex min-h-screen bg-background">
        <div style={{ padding: "4rem 2rem", textAlign: "center", color: "var(--ink)" }}>
          <p>{error}</p>
          <button onClick={() => window.location.reload()} style={{ marginTop: "1rem", padding: "0.5rem 1rem", background: "var(--green)", color: "#fff", border: "none", borderRadius: "8px", cursor: "pointer" }}>
            Reload
          </button>
        </div>
      </div>
    );
  }

  return (
    <div className="flex min-h-screen bg-background">
      <aside className="sticky top-0 hidden h-screen w-64 shrink-0 flex-col border-r border-sidebar-border bg-sidebar text-sidebar-foreground md:flex">
        <div className="flex items-center justify-between px-5 pt-5 pb-6">
          <a className="group inline-flex cursor-pointer items-center gap-2" href="/" onClick={(e) => { e.preventDefault(); navigate("home"); }}>
            <span className="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground shadow-sm shadow-primary/30 transition group-hover:rotate-6">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.25" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-gem size-4" aria-hidden="true">
                <path d="M10.5 3 8 9l4 13 4-13-2.5-6"></path>
                <path d="M17 3a2 2 0 0 1 1.6.8l3 4a2 2 0 0 1 .013 2.382l-7.99 10.986a2 2 0 0 1-3.247 0l-7.99-10.986A2 2 0 0 1 2.4 7.8l2.998-3.997A2 2 0 0 1 7 3z"></path>
                <path d="M2 9h20"></path>
              </svg>
            </span>
            <span className="font-serif text-xl font-semibold tracking-tight">Madini</span>
          </a>
          <button type="button" aria-label="Toggle theme" className="group/button inline-flex shrink-0 items-center justify-center rounded-md border border-transparent bg-clip-padding text-sm font-medium whitespace-nowrap transition-all outline-none select-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4 hover:bg-muted hover:text-foreground aria-expanded:bg-muted aria-expanded:text-foreground dark:hover:bg-muted/50 size-9">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-sun dark:hidden" aria-hidden="true">
              <circle cx="12" cy="12" r="4"></circle>
              <path d="M12 2v2"></path><path d="M12 20v2"></path><path d="m4.93 4.93 1.41 1.41"></path><path d="m17.66 17.66 1.41 1.41"></path><path d="M2 12h2"></path><path d="M20 12h2"></path><path d="m6.34 17.66-1.41 1.41"></path><path d="m19.07 4.93-1.41 1.41"></path>
            </svg>
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-moon hidden dark:block" aria-hidden="true">
              <path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401"></path>
            </svg>
          </button>
        </div>
        <nav className="flex flex-col gap-0.5 px-3">
          <a href="/library" onClick={(e) => { e.preventDefault(); navigate("library"); }} className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-sidebar-foreground/75 transition hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-library size-4" aria-hidden="true"><path d="m16 6 4 14"></path><path d="M12 6v14"></path><path d="M8 8v12"></path><path d="M4 4v16"></path></svg>Library</a>
          <a href="/capture" onClick={(e) => { e.preventDefault(); navigate("capture"); }} className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-sidebar-foreground/75 transition hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-circle-plus lucide-plus-circle size-4" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M8 12h8"></path><path d="M12 8v8"></path></svg>Capture</a>
          <a href="/feed" onClick={(e) => { e.preventDefault(); navigate("feed"); }} className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-sidebar-foreground/75 transition hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-newspaper size-4" aria-hidden="true"><path d="M15 18h-5"></path><path d="M18 14h-8"></path><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-4 0v-9a2 2 0 0 1 2-2h2"></path><rect width="8" height="4" x="10" y="6" rx="1"></rect></svg>Feed</a>
          <a href="/shelves" onClick={(e) => { e.preventDefault(); navigate("shelves"); }} className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-sidebar-foreground/75 transition hover:bg-sidebar-accent hover:text-sidebar-accent-foreground">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-book-bookmark lucide-book-marked size-4" aria-hidden="true"><path d="M10 2v7.751a.25.25 0 00.407.195l2.28-1.834a.5.5 0 01.627 0l2.28 1.834A.25.25 0 0016 9.751V2"></path><path d="M4 19.5v-15A2.5 2.5 0 016.5 2H19a1 1 0 011 1v18a1 1 0 01-1 1H6.5a1 1 0 010-5H20"></path></svg>Shelves</a>
          <a href="/communities" onClick={(e) => { e.preventDefault(); navigate("communities"); }} className="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-sidebar-accent-foreground bg-sidebar-accent">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-users size-4" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><path d="M16 3.128a4 4 0 0 1 0 7.744"></path><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><circle cx="9" cy="7" r="4"></circle></svg>Communities</a>
          {uiCommunities.filter((c) => isJoined(c.id)).map((community) => (
            <button key={community.id} onClick={() => navigate("community", community.id)} className={`flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition ${view === "community" && selectedId === community.id ? "bg-sidebar-accent text-sidebar-accent-foreground font-semibold" : "text-sidebar-foreground/75 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"}`}>
              <CommunityMark community={community} small /><span>{community.name}</span>
            </button>
          ))}
        </nav>
        <div className="mt-auto space-y-2 p-4">
          <button type="button" onClick={() => {}} className="group/button inline-flex shrink-0 items-center border border-transparent bg-clip-padding text-sm font-medium whitespace-nowrap transition-all outline-none select-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4 hover:bg-muted hover:text-foreground aria-expanded:bg-muted aria-expanded:text-foreground dark:hover:bg-muted/50 h-8 gap-1 rounded-[min(var(--radius-md),10px)] px-2.5 w-full justify-start text-muted-foreground">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-rotate-ccw" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg> Reset sample data</button>
          <button type="button" aria-label="Sign in to your account" className="group/button inline-flex shrink-0 items-center justify-center rounded-md border border-transparent bg-clip-padding text-sm font-medium whitespace-nowrap transition-all outline-none select-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4 bg-secondary text-secondary-foreground hover:bg-[color-mix(in_oklch,var(--secondary),var(--foreground)_5%)] aria-expanded:bg-secondary aria-expanded:text-secondary-foreground h-9 gap-1.5 px-2.5 w-full">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-log-in size-4" aria-hidden="true"><path d="m10 17 5-5-5-5"></path><path d="M15 12H3"></path><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path></svg>Sign In</button>
        </div>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex items-center justify-between border-b bg-background/85 px-4 py-3 backdrop-blur md:hidden">
          <a className="group inline-flex cursor-pointer items-center gap-2" href="/" onClick={(e) => { e.preventDefault(); navigate("home"); }}>
            <span className="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground shadow-sm shadow-primary/30 transition group-hover:rotate-6">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.25" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-gem size-4" aria-hidden="true">
                <path d="M10.5 3 8 9l4 13 4-13-2.5-6"></path>
                <path d="M17 3a2 2 0 0 1 1.6.8l3 4a2 2 0 0 1 .013 2.382l-7.99 10.986a2 2 0 0 1-3.247 0l-7.99-10.986A2 2 0 0 1 2.4 7.8l2.998-3.997A2 2 0 0 1 7 3z"></path>
                <path d="M2 9h20"></path>
              </svg>
            </span>
            <span className="font-serif text-xl font-semibold tracking-tight">Madini</span>
          </a>
          <div className="flex items-center gap-1">
            <button type="button" aria-label="Toggle theme" className="group/button inline-flex shrink-0 items-center justify-center rounded-md border border-transparent bg-clip-padding text-sm font-medium whitespace-nowrap transition-all outline-none select-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4 hover:bg-muted hover:text-foreground aria-expanded:bg-muted aria-expanded:text-foreground dark:hover:bg-muted/50 size-9">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-sun dark:hidden" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2"></path><path d="M12 20v2"></path><path d="m4.93 4.93 1.41 1.41"></path><path d="m17.66 17.66 1.41 1.41"></path><path d="M2 12h2"></path><path d="M20 12h2"></path><path d="m6.34 17.66-1.41 1.41"></path><path d="m19.07 4.93-1.41 1.41"></path></svg><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-moon hidden dark:block" aria-hidden="true"><path d="M20.985 12.486a9 9 0 1 1-9.473-9.472c.405-.022.617.46.402.803a6 6 0 0 0 8.268 8.268c.344-.215.825-.004.803.401"></path></svg>
            </button>
            <button type="button" aria-label="Sign in to your account" className="group/button inline-flex shrink-0 items-center justify-center border border-transparent bg-clip-padding text-sm font-medium whitespace-nowrap transition-all outline-none select-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 active:not-aria-[haspopup]:translate-y-px disabled:pointer-events-none disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-3 aria-invalid:ring-destructive/20 dark:aria-invalid:border-destructive/50 dark:aria-invalid:ring-destructive/40 [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4 bg-secondary text-secondary-foreground hover:bg-[color-mix(in_oklch,var(--secondary),var(--foreground)_5%)] aria-expanded:bg-secondary aria-expanded:text-secondary-foreground h-8 gap-1 rounded-[min(var(--radius-md),10px)] px-2.5">
              <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-log-in size-4" aria-hidden="true"><path d="m10 17 5-5-5-5"></path><path d="M15 12H3"></path><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path></svg>Sign In</button>
          </div>
        </header>

        <main className="flex-1 pb-24 md:pb-0">
          <div className="mx-auto w-full max-w-6xl px-4 py-6 sm:px-6 md:py-10">
            {view === "communities" ? (
              <CommunitiesPage uiCommunities={uiCommunities} joinedIds={joinedIds} onJoin={toggleJoin} onOpen={(id: number) => navigate("community", id)} />
            ) : (
              <>
                {view === "community" ? (
                  <CommunityHeader community={selected!} joined={isJoined(selected!.id)} onJoin={() => toggleJoin(selected!.id)} onCreate={() => setComposer(true)} />
                ) : (
                  <div className="feed-heading">
                    <div><span className="eyebrow">{view === "saved" ? "Your collection" : "Your feed"}</span><h1>{view === "saved" ? "Saved for later" : "Good morning,"}</h1><p>{view === "saved" ? "Ideas and conversations you wanted to return to." : "Here's what's happening across your communities today."}</p></div>
                    <div className="date-pill">Thursday <strong>24</strong></div>
                  </div>
                )}
                <div className="content-grid">
                  <section className="feed-column">
                    {view === "home" && <QuickComposer onOpen={() => setComposer(true)} />}
                    <div className="feed-toolbar">
                      <div>{["Best", "New", "Top"].map((item) => <button className={sort === item ? "active" : ""} onClick={() => setSort(item)} key={item}>{item}</button>)}</div>
                      <button className="filter-button">This week <Icon name="chevron" size={14} /></button>
                    </div>
                    <div className="posts">
                      {visiblePosts.length ? visiblePosts.map((post) => (
                        <PostCard
                          key={post.id}
                          post={post}
                          uiCommunities={uiCommunities}
                          onCommunity={(id: number) => navigate("community", id)}
                          onVote={(delta: number) => setPosts((all) => all.map((p) => p.id === post.id ? { ...p, votes: p.votes + delta } : p))}
                          onSave={() => setPosts((all) => all.map((p) => p.id === post.id ? { ...p, saved: !p.saved } : p))}
                          onShare={() => flash("Link copied to clipboard")}
                          onOpen={() => setSelectedPost(post)}
                        />
                      )) : <EmptyState view={view} onExplore={() => navigate("communities")} />}
                    </div>
                  </section>
                </div>
              </>
            )}
          </div>
        </main>
      </div>

      <nav className="fixed inset-x-0 bottom-0 z-40 flex justify-around border-t bg-background/95 px-1 pt-1.5 pb-[max(0.375rem,env(safe-area-inset-bottom))] backdrop-blur md:hidden">
        <a href="/library" onClick={(e) => { e.preventDefault(); navigate("library"); }} className="flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-0.5 rounded-md py-1 text-[10px] font-medium text-muted-foreground" data-status={view === "library" ? "active" : undefined}>
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-library size-5" aria-hidden="true"><path d="m16 6 4 14"></path><path d="M12 6v14"></path><path d="M8 8v12"></path><path d="M4 4v16"></path></svg>Library</a>
        <a href="/capture" onClick={(e) => { e.preventDefault(); navigate("capture"); }} className="flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-0.5 rounded-md py-1 text-[10px] font-medium text-muted-foreground" data-status={view === "capture" ? "active" : undefined}>
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-circle-plus lucide-plus-circle size-5" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M8 12h8"></path><path d="M12 8v8"></path></svg>Capture</a>
        <a href="/feed" onClick={(e) => { e.preventDefault(); navigate("feed"); }} className="flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-0.5 rounded-md py-1 text-[10px] font-medium text-muted-foreground" data-status={view === "feed" ? "active" : undefined}>
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-newspaper size-5" aria-hidden="true"><path d="M15 18h-5"></path><path d="M18 14h-8"></path><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-4 0v-9a2 2 0 0 1 2-2h2"></path><rect width="8" height="4" x="10" y="6" rx="1"></rect></svg>Feed</a>
        <a href="/shelves" onClick={(e) => { e.preventDefault(); navigate("shelves"); }} className="flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-0.5 rounded-md py-1 text-[10px] font-medium text-muted-foreground" data-status={view === "shelves" ? "active" : undefined}>
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-book-bookmark lucide-book-marked size-5" aria-hidden="true"><path d="M10 2v7.751a.25.25 0 00.407.195l2.28-1.834a.5.5 0 01.627 0l2.28 1.834A.25.25 0 0016 9.751V2"></path><path d="M4 19.5v-15A2.5 2.5 0 016.5 2H19a1 1 0 011 1v18a1 1 0 01-1 1H6.5a1 1 0 010-5H20"></path></svg>Shelves</a>
        <a href="/communities" onClick={(e) => { e.preventDefault(); navigate("communities"); }} className="flex min-w-0 flex-1 cursor-pointer flex-col items-center gap-0.5 rounded-md py-1 text-[10px] font-medium text-sidebar-accent-foreground !text-sidebar-accent-foreground" data-status={view === "communities" || view === "community" ? "active" : undefined}>
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="lucide lucide-users size-5" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><path d="M16 3.128a4 4 0 0 1 0 7.744"></path><path d="M22 21v-2a4 4 0 0 0-3-3.87"></path><circle cx="9" cy="7" r="4"></circle></svg>Communities</a>
      </nav>

      {composer && <Composer community={view === "community" ? selected! : uiCommunities[0]} onClose={() => setComposer(false)} onPost={async (title, body) => {
        const targetId = view === "community" ? selected!.id : uiCommunities[0]?.id;
        if (!targetId) return;
        try {
          await api.createCommunityPost(targetId, body);
          setComposer(false);
          flash("Your post is live");
          const data = await api.communityPosts(targetId);
          const communityMap = new Map(uiCommunities.map((c) => [c.id, c.name]));
          const mapped: UiPost[] = (data.posts ?? []).map((p: any) => mapPost(p, communityMap.get(p.communityId ?? targetId) ?? 'Community'));
          setPosts(mapped);
        } catch (err) {
          setNotice(err instanceof Error ? err.message : 'Could not create post.');
        }
      }} />}
      {selectedPost && <PostDetail post={selectedPost} uiCommunities={uiCommunities} onClose={() => setSelectedPost(null)} onSave={() => setPosts((all) => all.map((p) => p.id === selectedPost.id ? { ...p, saved: !p.saved } : p))} onShare={() => flash("Link copied to clipboard")} />}
      {notice && <div className="toast"><Icon name="check" size={16} />{notice}</div>}
    </div>
  );
}

function QuickComposer({ onOpen }: { onOpen: () => void }) {
  return <button className="quick-composer" onClick={onOpen}><span className="avatar small">AK</span><span>Share something with your communities…</span><i><Icon name="image" /></i><i><Icon name="link" /></i></button>;
}

function PostCard({ post, onCommunity, onVote, onSave, onShare, onOpen, uiCommunities }: { post: UiPost; onCommunity: (id: number) => void; onVote: (delta: number) => void; onSave: () => void; onShare: () => void; onOpen: () => void; uiCommunities: UiCommunity[] }) {
  const community = uiCommunities.find((c) => c.name === post.community);
  const [vote, setVote] = useState(0);
  const voteFor = (next: number) => { onVote(next - vote); setVote(next); };
  return <article className="post-card">
    <div className="post-meta">
      {community && <button onClick={() => onCommunity(community.id)}><CommunityMark community={community} small /><strong>{community.handle}</strong></button>}
      <span>·</span><span>{post.time} ago</span><span>·</span><span>by {post.author}</span>
      <button className="more-button" aria-label="More options"><Icon name="more" /></button>
    </div>
    <span className="post-tag">{post.tag}</span>
    <button className="post-title" onClick={onOpen}><h2>{post.title}</h2></button>
    <p>{post.body}</p>
    {post.visual && <div className="post-visual"><div className="visual-grid"><span>Frequency</span><b>High</b><span>Friction</span><b>Meaningful</b><span>Error cost</span><b>Recoverable</b></div><div className="visual-result"><Icon name="spark" size={24} /><strong>Good AI opportunity</strong><small>Assist, don't replace</small></div></div>}
    {post.kind === "article" && <button className="article-preview" onClick={onOpen}><div className="article-art"><Icon name="book" size={25} /></div><div><span>{post.source}</span><strong>Read the full field report</strong><small>{post.readTime} · Article</small></div><Icon name="chevron" /></button>}
    {post.kind === "poll" && <div className="poll-block">{post.pollOptions?.map((option) => <button key={option.label}><span style={{ width: `${option.percent}%` }} /><strong>{option.label}</strong><b>{option.percent}%</b></button>)}<small>1,842 votes · 2 days left</small></div>}
    {post.kind === "event" && post.event && <div className="event-block"><div className="event-date"><strong>{post.event.date.split(" ")[1]}</strong><span>{post.event.date.split(" ")[0]}</span></div><div><strong>Community session</strong><span>{post.event.time}</span><small>{post.event.location}</small></div><button onClick={onOpen}>View event</button></div>}
    {post.kind === "resource" && post.resource && <div className="resource-block"><div><Icon name="book" size={22} /></div><span><strong>{post.resource.format}</strong><small>{post.resource.size} · {post.resource.license}</small></span><button onClick={onOpen}>Open resource <Icon name="chevron" size={14} /></button></div>}
    {post.kind === "note" && <button className="reading-note" onClick={onOpen}><Icon name="book" size={18} /><p>{post.note}</p><span>Saved from “The Language of the Night”</span></button>}
    {post.kind === "gallery" && <button className="gallery-block" onClick={onOpen}><div><span>01</span></div><div><span>02</span></div><div><span>03</span><b>+9</b></div></button>}
    <div className="post-actions">
      <div className={`vote-control ${vote ? "voted" : ""}`}><button onClick={() => voteFor(vote === 1 ? 0 : 1)} aria-label="Upvote"><Icon name="arrowUp" size={17} /></button><strong>{post.votes >= 1000 ? `${(post.votes / 1000).toFixed(1)}k` : post.votes}</strong><button onClick={() => voteFor(vote === -1 ? 0 : -1)} aria-label="Downvote"><Icon name="arrowDown" size={17} /></button></div>
      <button onClick={onOpen}><Icon name="message" size={17} /> {post.comments}</button>
      <button onClick={onShare}><Icon name="share" size={17} /> Share</button>
      <button className={post.saved ? "saved" : ""} onClick={onSave}><Icon name="bookmark" size={17} /> {post.saved ? "Saved" : "Save"}</button>
    </div>
  </article>;
}

function PostDetail({ post, onClose, onSave, onShare, uiCommunities }: { post: UiPost; onClose: () => void; onSave: () => void; onShare: () => void; uiCommunities: UiCommunity[] }) {
  const community = uiCommunities.find((item) => item.name === post.community);
  const [choice, setChoice] = useState("");
  return <div className="modal-backdrop post-reader-backdrop" onMouseDown={(event) => event.target === event.currentTarget && onClose()}>
    <article className="post-reader" role="dialog" aria-modal="true" aria-label={post.title}>
      <div className="reader-top"><button className="reader-community">{community && <CommunityMark community={community} small />}<span><strong>{community ? community.handle : ''}</strong><small>{post.author} · {post.time} ago</small></span></button><button className="icon-button" onClick={onClose} aria-label="Close"><Icon name="close" /></button></div>
      <div className="reader-content">
        <span className="post-tag">{post.tag}</span><h1>{post.title}</h1><p className="reader-lead">{post.body}</p>
        {post.kind === "event" && post.event && <div className="reader-callout"><Icon name="users" /><div><strong>{post.event.date} · {post.event.time}</strong><span>{post.event.location}</span></div><button>Reserve a seat</button></div>}
        {post.kind === "resource" && post.resource && <div className="reader-callout"><Icon name="book" /><div><strong>{post.resource.format}</strong><span>{post.resource.size} · {post.resource.license}</span></div><button>Download</button></div>}
        {post.kind === "poll" && <div className="reader-poll">{post.pollOptions?.map((option) => <button className={choice === option.label ? "selected" : ""} onClick={() => setChoice(option.label)} key={option.label}><span>{option.label}</span><strong>{choice ? `${option.percent}%` : "Choose"}</strong></button>)}<small>{choice ? "Vote recorded · " : ""}1,842 votes · 2 days left</small></div>}
        {post.kind === "gallery" && <div className="reader-gallery">{["Systems", "Thresholds", "Direction", "Language", "Contrast", "Context"].map((label, index) => <div key={label}><span>{String(index + 1).padStart(2, "0")}</span><strong>{label}</strong></div>)}</div>}
        {post.note && <blockquote className="reader-quote">{post.note}</blockquote>}
        <div className="reader-story">
          {[
            "This conversation is just getting started. Add your perspective and help the community build on the idea.",
            "What have you observed in your own work? Share a specific example, question, or useful resource below.",
          ].map((paragraph) => (
            <p key={paragraph}>{paragraph}</p>
          ))}
        </div>
        <div className="reader-author"><span className="avatar small">{post.author.split(" ").map((part) => part[0]).join("")}</span><div><strong>Shared by {post.author}</strong><small>Contributor in {community ? community.name : post.community}</small></div><button>Follow</button></div>
      </div>
      <footer className="reader-actions"><button><Icon name="arrowUp" /> {post.votes >= 1000 ? `${(post.votes / 1000).toFixed(1)}k` : post.votes}</button><button><Icon name="message" /> {post.comments} comments</button><button onClick={onShare}><Icon name="share" /> Share</button><button className={post.saved ? "saved" : ""} onClick={onSave}><Icon name="bookmark" /> {post.saved ? "Saved" : "Save"}</button></footer>
    </article>
  </div>;
}

function CommunitiesPage({ uiCommunities, joinedIds, onJoin, onOpen }: { uiCommunities: UiCommunity[]; joinedIds: Set<number>; onJoin: (id: number) => void; onOpen: (id: number) => void }) {
  const [category, setCategory] = useState("All");
  const [query, setQuery] = useState("");

  const visibleCommunities = useMemo(() => {
    return uiCommunities.filter((c) => {
      const matchCategory = category === "All" || c.category === category;
      const matchQuery = !query.trim()
        || c.name.toLowerCase().includes(query.toLowerCase())
        || c.description.toLowerCase().includes(query.toLowerCase())
        || c.category.toLowerCase().includes(query.toLowerCase());
      return matchCategory && matchQuery;
    });
  }, [uiCommunities, category, query]);

  return <div className="communities-page">
    <section className="community-hero">
      <div><span className="eyebrow">Find your people</span><h1>Curiosity is better<br />when it’s shared.</h1><p>Join thoughtful communities, trade useful ideas, and learn alongside people who care about the same things.</p></div>
      <div className="orbit-art" aria-hidden="true"><div className="orbit orbit-one" /><div className="orbit orbit-two" /><span className="orb a">DT</span><span className="orb b">AI</span><span className="orb c">BR</span><span className="orb d">CB</span><div className="center-orb"><Icon name="users" size={28} /></div></div>
    </section>
    <div className="category-tabs">{["All", "Technology", "Design", "Culture", "Science", "Business"].map((item) => <button className={category === item ? "active" : ""} onClick={() => setCategory(item)} key={item}>{item}</button>)}</div>
    <div className="category-search">
      <Icon name="search" />
      <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search communities…" aria-label="Search communities" />
    </div>
    <div className="section-heading"><div><span className="eyebrow">Recommended for you</span><h2>Communities to explore</h2></div><span>Based on your interests</span></div>
    <div className="community-grid">{visibleCommunities.map((community, index) => <article className="community-card" key={community.id}>
      <div className="card-gradient" style={{ "--community": community.color } as React.CSSProperties}><span>{String(index + 1).padStart(2, "0")}</span><CommunityMark community={community} /></div>
      <div className="community-card-body"><button className="card-title" onClick={() => onOpen(community.id)}><h3>{community.name}</h3><Icon name="chevron" /></button><p>{community.description}</p><div className="member-line"><div className="mini-faces"><i /><i /><i /></div><strong>{community.members}</strong><span>members</span><span className="active-now">{community.active} online</span></div><button className={`join-button ${joinedIds.has(community.id) ? "joined" : ""}`} onClick={() => onJoin(community.id)}>{joinedIds.has(community.id) ? <><Icon name="check" size={16} /> Leave</> : "Join community"}</button></div>
    </article>)}</div>
  </div>;
}

function CommunityHeader({ community, joined, onJoin, onCreate }: { community: UiCommunity; joined: boolean; onJoin: () => void; onCreate: () => void }) {
  return <section className="community-header">
    <div className="community-cover" style={{ "--community": community.color } as React.CSSProperties}><span className="cover-word">Learn · Share · Grow</span><div className="cover-lines" /></div>
    <div className="community-profile"><CommunityMark community={community} /><div className="profile-copy"><span>{community.handle}</span><h1>{community.name}</h1><p>{community.description}</p><div><strong>{community.members}</strong> members <i /> <strong>{community.active}</strong> online</div></div><div className="profile-actions"><button className="outline-button" onClick={onCreate}><Icon name="plus" size={16} /> Create post</button><button className={`join-button ${joined ? "joined" : ""}`} onClick={onJoin}>{joined ? <><Icon name="check" size={16} /> Joined</> : "Join community"}</button></div></div>
    <div className="community-tabs"><button className="active">Posts</button><button>About</button><button>Resources</button><button>Members</button></div>
  </section>;
}

function Composer({ community, onClose, onPost }: { community: UiCommunity; onClose: () => void; onPost: (title: string, body: string) => void }) {
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  return <div className="modal-backdrop" role="presentation"><div className="composer-modal" role="dialog" aria-modal="true" aria-label="Create a post"><div className="modal-head"><div><span className="eyebrow">Create a post</span><h2>Share with the community</h2></div><button className="icon-button" onClick={onClose} aria-label="Close"><Icon name="close" /></button></div><div className="posting-to"><span>Posting to</span><CommunityMark community={community} small /><strong>{community.handle}</strong><Icon name="chevron" size={14} /></div><div className="post-type-tabs"><button className="active"><Icon name="message" /> Discussion</button><button><Icon name="link" /> Link</button><button><Icon name="image" /> Image</button></div><label>Title <span>{title.length}/180</span><input autoFocus maxLength={180} value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Give your post a clear title" /></label><label>What do you want to share?<textarea value={body} onChange={(e) => setBody(e.target.value)} placeholder="Add context, an idea, or a question…" /></label><div className="modal-actions"><button onClick={onClose}>Cancel</button><button className="publish" disabled={!title.trim()} onClick={() => onPost(title, body)}>Publish post</button></div></div></div>;
}

function EmptyState({ view, onExplore }: { view: string; onExplore: () => void }) {
  return <div className="empty-state"><div><Icon name={view === "saved" ? "bookmark" : "search"} size={28} /></div><h3>{view === "saved" ? "Nothing saved yet" : "No conversations found"}</h3><p>{view === "saved" ? "Save thoughtful posts and they’ll wait for you here." : "Try another search or explore a new community."}</p><button onClick={onExplore}>Explore communities</button></div>;
}

function TrendingCard({ onOpen, joinedIds, onJoin, uiCommunities }: { onOpen: (id: number) => void; joinedIds: Set<number>; onJoin: (id: number) => void; uiCommunities: UiCommunity[] }) {
  return <section className="rail-card"><div className="rail-title"><div><span className="eyebrow">Growing now</span><h3>Communities for you</h3></div><Icon name="users" /></div>
    {uiCommunities.slice(1, 4).map((community) => <div className="community-row" key={community.id}><button className="community-info" onClick={() => onOpen(community.id)}><CommunityMark community={community} small /><span><strong>{community.name}</strong><small>{community.members} members</small></span></button><button className={`join-small ${joinedIds.has(community.id) ? "joined" : ""}`} onClick={() => onJoin(community.id)}>{joinedIds.has(community.id) ? "Joined" : "Join"}</button></div>)}
    <button className="text-link" onClick={() => onOpen(uiCommunities[4]?.id ?? 0)}>View all communities <Icon name="chevron" size={14} /></button>
  </section>;
}

function DiscussionCard() {
  return <section className="rail-card discussion"><span className="eyebrow">Conversation of the day</span><h3>What’s a belief you changed your mind about recently?</h3><div className="stacked-avatars"><i>MC</i><i>NW</i><i>AO</i><span>+38</span></div><small>126 people are talking</small><button>Join the conversation</button></section>;
}

export default App;