import { useEffect, useState } from 'react';
import { api, getSessionUser, isSignedIn, type Community, type LearningPath } from '../api';
import { Icon } from './App';

interface Reply { id: number; author: string; body: string }
interface Post {
  id: number;
  body: string | null;
  author: string | null;
  createdAt: string;
  comments: Reply[];
  credit: { id: number; title: string; creator: string; platform: string; sourceUrl: string } | null;
}

function Mark({ room }: { room: Community }) {
  return <span className="community-mark small" style={{ background: colors[room.id % colors.length] }}>
    {room.name.split(/\s+/).slice(0, 2).map((word) => word[0]).join('').toUpperCase()}
  </span>;
}

const colors = ['#287a69', '#6d5bd0', '#397e9d', '#a65f7c', '#986132'];

export default function Live({ roomId, directory }: { roomId?: number; directory: boolean }) {
  const [rooms, setRooms] = useState<Community[]>([]);
  const [posts, setPosts] = useState<Array<Post & { room: Community }>>([]);
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState('');
  const [tab, setTab] = useState('Posts');
  const [sort, setSort] = useState('New');
  const [shelves, setShelves] = useState<LearningPath[]>([]);
  const [members, setMembers] = useState<string[]>([]);
  const [notice, setNotice] = useState('Loading communities…');
  const [menu, setMenu] = useState(false);
  const [compose, setCompose] = useState(false);
  const [saved, setSaved] = useState<number[]>([]);
  const user = getSessionUser();
  const selected = rooms.find((room) => room.id === roomId);
  const joined = rooms.filter((room) => room.membership === 'member');

  useEffect(() => {
    let active = true;
    api.communities().then(async ({ communities }) => {
      if (!active) return;
      setRooms(communities);
      const feeds = await Promise.allSettled(communities.filter((room) => room.membership === 'member').map(async (room) => {
        const response = await api.communityPosts(room.id);
        return (response.posts as Post[]).map((post) => ({ ...post, room }));
      }));
      if (!active) return;
      setPosts(feeds.flatMap((result) => result.status === 'fulfilled' ? result.value : []));
      setNotice(feeds.some((result) => result.status === 'rejected') ? 'Some discussions could not be loaded.' : '');
    }).catch(() => { if (active) setNotice('Couldn’t load communities. Reload to try again.'); });
    return () => { active = false; };
  }, []);

  async function join(room: Community) {
    if (!isSignedIn()) { location.href = '/auth/sign-in'; return; }
    try {
      const result = await api.joinCommunity(room.id);
      setRooms((current) => current.map((item) => item.id === room.id ? { ...item, membership: result.membership.status } : item));
      setNotice('Membership request sent.');
    } catch { setNotice('Couldn’t request membership. Try again.'); }
  }

  function membership(room: Community) {
    const unavailable = ['member', 'requested'].includes(room.membership ?? '') || room.visibility === 'invite_only';
    return <button type="button" className={room.membership === 'member' ? 'join-button joined' : 'join-button'}
      disabled={unavailable} onClick={() => void join(room)}>
      {room.membership === 'member' ? 'Joined' : room.membership === 'requested' ? 'Requested' : room.visibility === 'invite_only' ? 'Invite only' : 'Request to join'}
    </button>;
  }

  async function selectTab(next: string) {
    setTab(next);
    if (!selected) return;
    try {
      if (next === 'Resources') setShelves((await api.communityShelves(selected.id)).shelves);
      if (next === 'Members') setMembers((await api.communityMembers(selected.id)).members.map((member) => member.name));
    } catch { setNotice(next === 'Resources' ? 'Join this community to see its shared shelves.' : 'Couldn’t load members.'); }
  }

  const term = query.trim().toLowerCase();
  const visibleRooms = rooms.filter((room) => (!category || room.category === category)
    && [room.name, room.description, room.category].some((value) => value?.toLowerCase().includes(term)));
  const visiblePosts = posts.filter((post) => (!roomId || post.room.id === roomId)
    && [post.body, post.credit?.title, post.author, post.room.name].some((value) => value?.toLowerCase().includes(term)))
    .sort((a, b) => (sort === 'Top' ? b.comments.length - a.comments.length : 0) || Date.parse(b.createdAt) - Date.parse(a.createdAt));

  return <div className="app-shell">
    <header className="topbar">
      <button className="mobile-menu icon-button" aria-label="Open navigation" onClick={() => setMenu(!menu)}><Icon name="menu" /></button>
      <a className="brand" href="/communities/live"><span className="brand-glyph">m</span><span>madini</span></a>
      <label className="search-wrap"><Icon name="search" /><input aria-label="Search" placeholder="Search communities and conversations" value={query} onChange={(event) => setQuery(event.target.value)} /></label>
      <div className="top-actions">
        {joined.length > 0 && <button className="create-button" onClick={() => setCompose(true)}><Icon name="plus" /> Create</button>}
        <a className="avatar small" aria-label={user ? 'Open Library' : 'Sign in'} href={user ? '/library' : '/auth/sign-in'}>{user?.name.slice(0, 2).toUpperCase() ?? '↗'}</a>
      </div>
    </header>
    <aside className={menu ? 'sidebar open' : 'sidebar'}>
      <nav><p className="nav-label">Discover</p>
        <a className="madini-return" href="/communities/live">Home</a>
        <a className="madini-return" href="/communities/explore">Explore communities</a>
        <a className="madini-return" href="/library">Saved in Library</a>
      </nav>
      <div className="sidebar-divider" />
      <div className="your-communities"><p className="nav-label">Your communities</p>
        {joined.map((room) => <a className="madini-return live-room-link" key={room.id} href={`/communities/${room.id}`}><Mark room={room} />{room.name}</a>)}
      </div>
    </aside>
    {menu && <button className="nav-scrim" aria-label="Close navigation" onClick={() => setMenu(false)} />}
    <main className="main">
      {directory ? <div className="communities-page">
        <section className="community-hero"><div><h1>Curiosity is better<br />when it’s shared.</h1><p>Join thoughtful communities, trade useful ideas, and learn alongside people who care about the same things.</p></div>
          <div className="orbit-art" aria-hidden="true"><div className="orbit" /><div className="orbit orbit-two" /><span className="orb a">✦</span><span className="orb b">✦</span><span className="orb c">✦</span><span className="orb d">✦</span><span className="center-orb"><Icon name="users" size={28} /></span></div>
        </section>
        <div className="category-tabs">{['', ...new Set(rooms.flatMap((room) => room.category ? [room.category] : []))].map((item) => <button key={item} className={item === category ? 'active' : ''} aria-pressed={item === category} onClick={() => setCategory(item)}>{item || 'All'}</button>)}</div>
        <div className="section-heading"><h2>Communities worth joining</h2></div>
        <div className="community-grid">{visibleRooms.map((room) => <article className="community-card" key={room.id}>
          <div className="card-gradient" style={{ '--community': colors[room.id % colors.length] } as React.CSSProperties}><Mark room={room} /></div>
          <div className="community-card-body"><a className="card-title" href={`/communities/${room.id}`}><h3>{room.name}</h3><Icon name="chevron" /></a><p>{room.description}</p>
            <div className="member-line">{room.memberCount} members</div>{membership(room)}</div>
        </article>)}</div>
        {!visibleRooms.length && !notice && <p>No matching communities.</p>}
      </div> : <>
        {selected ? <section className="community-header" style={{ '--community': colors[selected.id % colors.length] } as React.CSSProperties}>
          <div className="community-cover"><span className="cover-word">Learn · Share · Grow</span><div className="cover-lines" /></div>
          <div className="community-profile"><Mark room={selected} /><div className="profile-copy"><h1>{selected.name}</h1><p>{selected.description}</p><p>{selected.memberCount} members</p></div><div className="profile-actions">{membership(selected)}</div></div>
          <div className="community-tabs">{['Posts', 'About', 'Resources', 'Members'].map((name) => <button key={name} className={tab === name ? 'active' : ''} aria-pressed={tab === name} onClick={() => void selectTab(name)}>{name}</button>)}</div>
        </section> : <div className="feed-heading"><div><h1>{roomId ? 'Community' : user ? `Hello, ${user.name.split(' ')[0]}.` : 'Community feed'}</h1><p>{roomId ? '' : 'See what your communities are talking about.'}</p></div></div>}
        {selected && tab !== 'Posts' ? <section className="rail-card live-tab-panel">
          {tab === 'About' && <p>{selected.description || 'No description yet.'}</p>}
          {tab === 'Resources' && (shelves.length ? shelves.map((shelf) => <p key={shelf.id}><a href={`/shelves/${shelf.id}`}>{shelf.title}</a></p>) : <p>No shared shelves to show.</p>)}
          {tab === 'Members' && (members.length ? members.map((name, index) => <p key={index}>{name}</p>) : <p>No members to show.</p>)}
        </section> : <div className="content-grid">
          <section className="feed-column">
            {joined.length > 0 && (!roomId || selected?.membership === 'member') && <button className="quick-composer" onClick={() => setCompose(true)}>Share something with your communities…</button>}
            <div className="feed-toolbar"><div>{['New', 'Top'].map((name) => <button key={name} className={sort === name ? 'active' : ''} aria-pressed={sort === name} onClick={() => setSort(name)}>{name}</button>)}</div></div>
            <div className="posts">{visiblePosts.map((post) => <article className="post-card" key={post.id}>
              <div className="post-meta"><a className="live-room-link" href={`/communities/${post.room.id}`}><Mark room={post.room} /><strong>{post.room.name}</strong></a><span>{post.author ?? 'Member'}</span></div>
              {post.credit && <h2>{post.credit.title}</h2>}<p className="live-post-body">{post.body}</p>
              {post.credit && <p>{post.credit.creator} · {post.credit.platform}</p>}
              <div className="post-actions">{post.credit && <button onClick={async () => {
                try { await api.savePublication(post.credit!.id); setSaved((current) => [...current, post.id]); }
                catch { setNotice('Couldn’t save this resource.'); }
              }} disabled={saved.includes(post.id)}>{saved.includes(post.id) ? 'Saved to Library' : 'Save to Library'}</button>}</div>
              <details className="live-replies"><summary>{post.comments.length} {post.comments.length === 1 ? 'reply' : 'replies'}</summary>
                {post.comments.map((reply) => <p key={reply.id}><strong>{reply.author}</strong> {reply.body}</p>)}
                <form onSubmit={async (event) => {
                  event.preventDefault();
                  const form = event.currentTarget;
                  const field = form.elements.namedItem('reply') as HTMLTextAreaElement;
                  const button = form.querySelector('button')!;
                  if (!field.value.trim() || button.disabled) return;
                  button.disabled = true;
                  try {
                    const response = await api.replyToCommunityPost(post.room.id, post.id, field.value.trim());
                    setPosts((all) => all.map((item) => item.id === post.id ? { ...item, comments: [...item.comments, response.comment] } : item));
                    field.value = '';
                  } catch { setNotice('Couldn’t send your reply.'); }
                  finally { button.disabled = false; }
                }}><textarea name="reply" required maxLength={1000} aria-label="Write a reply" placeholder="Write a reply" /><button className="join-button">Reply</button></form>
              </details>
            </article>)}</div>
            {!visiblePosts.length && !notice && <p>{selected && selected.membership !== 'member' ? 'Join this community to read its discussions.' : 'No conversations to show yet.'}</p>}
          </section>
          <aside className="right-rail"><section className="rail-card"><h3>Communities for you</h3>{rooms.slice(0, 3).map((room) => <p key={room.id}><a className="live-room-link" href={`/communities/${room.id}`}><Mark room={room} />{room.name}</a></p>)}<a className="text-link" href="/communities/explore">View all communities</a></section></aside>
        </div>}
      </>}
      <p role="status" className="live-notice">{notice}</p>
    </main>
    {compose && <div className="modal-backdrop"><form className="composer-modal" role="dialog" aria-modal="true" aria-label="Create post" onSubmit={async (event) => {
      event.preventDefault();
      const form = event.currentTarget;
      const fields = new FormData(form);
      const button = form.querySelector<HTMLButtonElement>('button[type="submit"]')!;
      const title = String(fields.get('title') ?? '').trim();
      if (!title || button.disabled) return;
      const body = String(fields.get('body') ?? '').trim();
      const destination = Number(fields.get('room'));
      button.disabled = true;
      try { await api.createCommunityPost(destination, [title, body].filter(Boolean).join('\n\n')); location.href = `/communities/${destination}`; }
      catch { setNotice('Couldn’t publish the post.'); button.disabled = false; }
    }}>
      <div className="modal-head"><h2>Share with the community</h2><button type="button" className="icon-button" aria-label="Close" onClick={() => setCompose(false)}><Icon name="close" /></button></div>
      <label>Community <select name="room" defaultValue={joined.some((room) => room.id === roomId) ? roomId : joined[0]?.id}>{joined.map((room) => <option key={room.id} value={room.id}>{room.name}</option>)}</select></label>
      <label>Title <input name="title" required maxLength={180} /></label>
      <label>What do you want to share? <textarea name="body" maxLength={1818} /></label>
      <div className="modal-actions"><button type="button" onClick={() => setCompose(false)}>Cancel</button><button type="submit" className="publish">Publish post</button></div>
      <p role="status">{notice}</p>
    </form></div>}
  </div>;
}
