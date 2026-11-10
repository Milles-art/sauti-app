import React, { createContext, useContext, useEffect, useState, useSyncExternalStore } from 'react';
import { createRoot } from 'react-dom/client';
import { Home, Compass, UsersRound, Download, SquarePlus, Library, Bell, Settings, Sun, Moon, Heart, MessageCircle, Repeat2, Share2, BadgeCheck, Headphones, Search, Hash, TrendingUp, ArrowLeft, UserPlus, UserRound, LogOut, Check, MapPin, CalendarDays, X, Link as LinkIcon, Copy, Bookmark, ExternalLink, Trash2, Image as ImageIcon, Video, Send } from 'lucide-react';
import { api, ApiError, onSignedOut, tokenStore, useResource, type Author, type Post, type PostComment, type User } from './api';
import './styles.css';

const nav = [ {href:'/',label:'Home',Icon:Home}, {href:'/explore',label:'Explore',Icon:Compass}, {href:'/communities',label:'Communities',Icon:UsersRound}, {href:'/downloader',label:'Downloader',Icon:Download}, {href:'/create',label:'Create',Icon:SquarePlus}, {href:'/library',label:'My Library',Icon:Library}, {href:'/notifications',label:'Notifications',Icon:Bell}, {href:'/settings',label:'Settings',Icon:Settings} ];
const placeholders = {
  '/communities': {title:'Communities',subtitle:'Find your people.',heading:'Communities are on their way',description:'Browse communities, read what they are about, and see who is in them.',Icon:UsersRound},
  '/downloader': {title:'Content Downloader',subtitle:'Paste a link to preview content.',heading:'The downloader is on its way',description:'Paste a link to check it and preview what is available.',Icon:Download},
  '/library': {title:'My Library',subtitle:'Everything you have saved.',heading:'Your library is on its way',description:'Saved posts, downloads, and collections will be kept here.',Icon:Library},
  '/notifications': {title:'Notifications',subtitle:'What is new for you.',heading:'Notifications are on their way',description:'Likes, comments, and new followers will show up here.',Icon:Bell},
  '/settings': {title:'Settings',subtitle:'Make Sauti yours.',heading:'Settings are on their way',description:'Profile, appearance, and language options will live here.',Icon:Settings},
};
const getLocation = () => window.location.pathname + window.location.search;
function navigate(href:string) { if(getLocation()===href) return; history.pushState(null,'',href); window.dispatchEvent(new PopStateEvent('popstate')); window.scrollTo({top:0,behavior:'instant'}); }
function Link({href,children,onClick,...props}:React.AnchorHTMLAttributes<HTMLAnchorElement> & {href:string}) { return <a href={href} {...props} onClick={e=>{onClick?.(e);if(!e.defaultPrevented&&!e.metaKey&&!e.ctrlKey&&!e.shiftKey&&!e.altKey&&e.button===0&&!props.target&&href.startsWith('/')){e.preventDefault();navigate(href);}}}>{children}</a>; }
function useLocation(){ return useSyncExternalStore(cb=>{window.addEventListener('popstate',cb);return()=>window.removeEventListener('popstate',cb);},getLocation); }
function readStored<T,>(key:string,fallback:T):T {try{return JSON.parse(localStorage.getItem(key)||'null')??fallback;}catch{return fallback;}}
function useStored<T,>(key:string,fallback:T){const [value,setValue]=useState<T>(()=>readStored(key,fallback));useEffect(()=>{try{localStorage.setItem(key,JSON.stringify(value));}catch{}},[key,value]);return [value,setValue] as const;}
const ToastContext=createContext<(message:string)=>void>(()=>{});
type AuthValue={user:User|null;signIn:(token:string,user:User)=>void;signOut:()=>void};
const AuthContext=createContext<AuthValue>({user:null,signIn:()=>{},signOut:()=>{}});
const format=(n:number)=>n>=1000?`${(n/1000).toFixed(1).replace(/\.0$/,'')}K`:String(n);
const filterHref=(key:string,value:string)=>`/explore?${key}=${encodeURIComponent(value)}`;

function App(){
  const location=useLocation(), path=location.split('?')[0];
  const [theme,setTheme]=useStored('sauti-theme-preference','system');
  const [dark,setDark]=useState(()=>document.documentElement.classList.contains('dark'));
  const [toast,setToast]=useState('');
  const [user,setUser]=useStored<User|null>('sauti-user',null);
  useEffect(()=>{const media=matchMedia('(prefers-color-scheme: dark)');const sync=()=>{const next=theme==='dark'||(theme==='system'&&media.matches);setDark(next);document.documentElement.classList.toggle('dark',next);document.documentElement.style.colorScheme=next?'dark':'light';try{localStorage.setItem('sauti-theme',theme);}catch{}};sync();media.addEventListener('change',sync);return()=>media.removeEventListener('change',sync);},[theme]);
  useEffect(()=>{if(toast){const timer=setTimeout(()=>setToast(''),3500);return()=>clearTimeout(timer);}},[toast]);
  useEffect(()=>{if(!tokenStore.get()){if(user)setUser(null);return;}if(user)return;api.me().then(r=>setUser(r.user)).catch(()=>{tokenStore.set(null);setUser(null);});},[]);
  useEffect(()=>onSignedOut(()=>setUser(null)),[]);
  useEffect(()=>{const title=path==='/login'?'Sign in':path==='/register'?'Create account':nav.find(n=>n.href===path)?.label || (path.startsWith('/creator/')?'Creator profile':path.startsWith('/post/')?'Post':'Page not found');document.title=`Sauti · ${path==='/'?'Home feed':title}`;},[path]);
  const toggleTheme=()=>setTheme(dark?'light':'dark');
  const signIn=(token:string,next:User)=>{tokenStore.set(token);setUser(next);};
  const signOut=()=>{api.logout().catch(()=>{});tokenStore.set(null);setUser(null);};
  const themeButton=<button className="icon-button theme-toggle" onClick={toggleTheme} aria-label="Toggle theme" title={dark?'Switch to light mode':'Switch to dark mode'}>{dark?<Sun size={16}/>:<Moon size={16}/>}</button>;
  return <AuthContext.Provider value={{user,signIn,signOut}}><ToastContext.Provider value={setToast}><div className="app-shell"><a className="skip-link" href="#main">Skip to content</a><aside className="sidebar"><Brand/><nav aria-label="Main">{nav.slice(0,4).map(n=><NavLink key={n.href} item={n} active={path===n.href}/>)}</nav><div className="personal"><p className="nav-label">You</p><nav aria-label="Personal">{nav.slice(4).map(n=><NavLink key={n.href} item={n} active={path===n.href}/>)}</nav></div><div className="sidebar-footer"><div className="footer-account"><p>{user?<>Signed in as <strong>{user.name}</strong></>:<>Free and open. <Link href="/explore">Start exploring</Link></>}</p>{user?<button className="footer-auth" onClick={signOut}>Sign out</button>:<Link className="footer-auth" href="/login">Sign in</Link>}</div>{themeButton}</div></aside><header className="mobile-header"><Brand/><div className="header-actions">{user?<button className="icon-button" onClick={signOut} aria-label={`Sign out of ${user.name}`} title={`Signed in as ${user.name}`}><LogOut size={17}/></button>:<Link className="icon-button" href="/login" aria-label="Sign in"><UserRound size={17}/></Link>}<Link className="icon-button" href="/downloader" aria-label="Content downloader"><Download size={17}/></Link><Link className="icon-button" href="/settings" aria-label="Settings"><Settings size={17}/></Link>{themeButton}</div></header><main id="main" tabIndex={-1}><div className="content">{path==='/'?<Feed/>:path==='/explore'?<Explore location={location}/>:path==='/login'?<AuthPage mode="login"/>:path==='/register'?<AuthPage mode="register"/>:path==='/create'?<CreatePage/>:path.startsWith('/creator/')?<Profile handle={decodeURIComponent(path.slice(9))}/>:path.startsWith('/post/')?<PostDetail id={path.slice(6)}/>:path in placeholders?<Placeholder info={placeholders[path as keyof typeof placeholders]}/>:<Empty title="Page not found" description="This page could not be found. Return to the feed to keep exploring." Icon={Compass}/>}</div></main><nav className="mobile-nav" aria-label="Mobile navigation">{[nav[0],nav[1],nav[4],nav[2],nav[5]].map(n=><NavLink key={n.href} item={n} active={path===n.href}/>)}</nav>{toast&&<div role="status" className="toast"><Check size={17}/>{toast}<button className="icon-button" aria-label="Dismiss notification" onClick={()=>setToast('')}><X size={15}/></button></div>}</div></ToastContext.Provider></AuthContext.Provider>;
}
function Brand(){return <Link className="brand" href="/" aria-label="Sauti home"><span className="brand-mark">S</span><span>Sauti</span></Link>;}
function NavLink({item:{href,label,Icon},active}:{item:typeof nav[number];active:boolean}){return <Link href={href} className={`nav-link${active?' active':''}`} aria-current={active?'page':undefined}><Icon size={20}/><span>{label}</span></Link>;}
function PageHeading({title,eyebrow,subtitle,children}:{title:string;eyebrow?:string;subtitle?:string;children?:React.ReactNode}){return <header className="page-heading"><div>{eyebrow&&<p className="eyebrow">{eyebrow}</p>}<h1>{title}</h1>{subtitle&&<p className="subtitle">{subtitle}</p>}</div>{children}</header>;}
function Feed(){const [expanded,setExpanded]=useState(false);const {user}=useContext(AuthContext);const {data,loading,error,reload}=useResource(()=>api.posts(),[user?.id??null]);const posts=data??[];return <><PageHeading title="Home feed" eyebrow="Fresh today"><Link className="button secondary small" href="/explore"><Compass size={16}/>Explore</Link></PageHeading>{loading?<Loading/>:error?<ErrorState error={error} reload={reload}/>:<div className="feed">{(expanded?posts:posts.slice(0,10)).map(p=><PostCard key={p.id} post={p}/>)}{!expanded?<button className="button secondary full" onClick={()=>setExpanded(true)}>Load more posts</button>:<p className="feed-end">You’re all caught up.</p>}</div>}</>;}
function Avatar({author,small=false,large=false}:{author:Author;small?:boolean;large?:boolean}){const [failed,setFailed]=useState(false);return <span className={`avatar${small?' avatar-small':''}${large?' avatar-large':''}`}>{author.avatar&&!failed?<img src={author.avatar} alt="" loading="lazy" onError={()=>setFailed(true)}/>:author.name[0]}</span>;}
function Verified({author}:{author:Author}){return author.verified?<BadgeCheck className="verified" size={15} aria-label="Verified creator"/>:null;}
function AuthorLine({author,date,small=false}:{author:Author;date?:string;small?:boolean}){return <div className="author-line"><Link href={`/creator/${author.handle}`} aria-label={`View ${author.name}'s profile`}><Avatar author={author} small={small}/></Link><div className="author-info"><Link className="author-name" href={`/creator/${author.handle}`}><span>{author.name}</span><Verified author={author}/></Link><p>@{author.handle}{date&&<> · <time dateTime={date}>{date.slice(0,10)}</time></>}</p></div></div>;}
function PostCard({post,detail=false,children}:{post:Post;detail?:boolean;children?:React.ReactNode}){
 const notify=useContext(ToastContext),{user}=useContext(AuthContext);
 const [override,setOverride]=useState<{id:string;liked:boolean;likes:number}|null>(null),[busy,setBusy]=useState(false);
 const view=override&&override.id===post.id?override:{liked:!!(user&&post.liked),likes:post.likes};
 const toggleLike=async()=>{if(!user){notify('Sign in to like posts.');return;}const next=!view.liked;setOverride({id:post.id,liked:next,likes:view.likes+(next?1:-1)});setBusy(true);try{const r=next?await api.like(post.id):await api.unlike(post.id);setOverride({id:post.id,liked:r.liked,likes:r.likes});}catch(e){setOverride({id:post.id,liked:!next,likes:view.likes});notify(e instanceof ApiError?e.message:'We could not save your like. Try again.');}finally{setBusy(false);}};
 const [shareOpen,setShareOpen]=useState(false);
 const liked=view.liked;
 const source=post.source;
 return <article className="post-card">{source&&<p className="repost-label"><Repeat2 size={14}/>Reposted from @{source.handle}</p>}<div className="post-header"><AuthorLine author={post.author} date={post.date}/><Link className="badge" href={filterHref('category',post.category??'')}>{post.category}</Link></div><Link className="post-body" href={`/post/${post.id}`}><p>{post.body}</p></Link>{source&&<Link href={`/post/${source.id}`} className="quoted-post"><AuthorLineText handle={source.handle} author={source.author}/><p>{source.body}</p><img src={source.media} alt="Golden hour wildlife in the Mara" loading="lazy"/></Link>}{post.kind==='image'&&<img className="post-image" src={post.media??undefined} alt={post.body} loading="lazy"/>}{post.kind==='video'&&<video className="post-video" src={post.media??undefined} poster={post.poster??undefined} controls preload="none" playsInline aria-label={post.body}/>} {post.kind==='audio'&&<div className="audio-player"><img src={post.poster??undefined} alt="" loading="lazy"/><div><p><Headphones size={16}/>{post.title}</p><audio src={post.media??undefined} controls preload="none" aria-label={post.title??undefined}/></div></div>}{post.tags.length>0&&<ul className="post-tags">{post.tags.map(tag=><li key={tag}><Link href={filterHref('q',`#${tag}`)}>#{tag}</Link></li>)}</ul>}<div className="post-actions"><div className="post-counts"><button className={`stat-button${liked?' liked':''}`} aria-label={`${view.likes} likes`} aria-pressed={liked} disabled={busy} onClick={toggleLike}><Heart size={16} fill={liked?'currentColor':'none'}/>{format(view.likes)}</button><Link className="stat-button" href={`/post/${post.id}`} aria-label={`${post.comments} comments`}><MessageCircle size={16}/>{format(post.comments)}</Link><button className="stat-button" aria-label={`${post.reposts} reposts`} onClick={()=>notify('Public reposting will be available when accounts launch.')}><Repeat2 size={16}/>{format(post.reposts)}</button></div><button className="button ghost small" onClick={()=>setShareOpen(true)}><Share2 size={15}/>Share</button></div>{detail&&<div className="comments-panel">{children}</div>}{shareOpen&&<ShareDialog title="Share this post" url={`${window.location.origin}/post/${post.id}`} close={()=>setShareOpen(false)}/>}</article>;
}
function AuthorLineText({handle,author}:{handle:string;author?:Author}){return author?<div className="author-line"><Avatar author={author} small/><div className="author-info"><span className="author-name">{author.name}<Verified author={author}/></span><p>@{author.handle} · 2026-11-08</p></div></div>:<p>@{handle}</p>;}

function Explore({location}:{location:string}){
 const {user}=useContext(AuthContext);
 const params=new URLSearchParams(location.split('?')[1]), q=params.get('q')||'', category=params.get('category')||'';
 const [search,setSearch]=useState(q);
 useEffect(()=>setSearch(q),[q]);
 useEffect(()=>{if(search===q)return;const timer=setTimeout(()=>navigate(search.trim()?filterHref('q',search.trim()):'/explore'),300);return()=>clearTimeout(timer);},[search,q]);
 const {data:bundle,loading,error,reload}=useResource(()=>Promise.all([api.posts(),api.authors(),api.categories(),api.trending()]),[user?.id??null]);
 const posts=bundle?.[0]??[], authors=bundle?.[1]??[], categories=bundle?.[2]??[], trending=bundle?.[3]??[];
 const normalized=q.toLowerCase().replace(/^#/,'');
 const results=posts.filter(p=>(!category||p.category===category)&&(!normalized||`${p.body} ${p.tags.join(' ')} ${p.category} ${p.author.name} ${p.handle}`.toLowerCase().includes(normalized)));
 const creatorResults=normalized?authors.filter(a=>`${a.name} ${a.handle} ${a.bio}`.toLowerCase().includes(normalized)):[];
 if(loading)return <><PageHeading title="Explore" eyebrow="Discover"/><Loading/></>;
 if(error)return <><PageHeading title="Explore" eyebrow="Discover"/><ErrorState error={error} reload={reload}/></>;
 return <><PageHeading title="Explore" eyebrow="Discover"/><div className="search-field"><Search size={17}/><input type="search" aria-label="Search" placeholder="Search posts, creators, and topics" value={search} onChange={e=>setSearch(e.target.value)}/>{search&&<button className="icon-button" aria-label="Clear search" onClick={()=>{setSearch('');navigate('/explore');}}><X size={15}/></button>}</div>{q||category?<div className="explore-results"><div className="results-heading"><h2>{category||`Results for “${q}”`}</h2><Link className="button ghost small" href="/explore"><X size={15}/>Clear</Link></div><p className="results-count">{results.length} posts{creatorResults.length?` · ${creatorResults.length} creators`:''}</p>{creatorResults.length>0&&<section><h2>Creators</h2><div className="creator-grid">{creatorResults.map(a=><CreatorCard key={a.handle} author={a}/>)}</div></section>}<div className="feed">{results.map(p=><PostCard key={p.id} post={p}/>)}{!results.length&&!creatorResults.length&&<Empty title="No results found" description="Try a different keyword, creator name, or topic." Icon={Search}/>}</div></div>:<div className="explore-sections"><section><h2>Categories</h2><div className="category-grid">{categories.map(c=><Link className="category-card" href={filterHref('category',c.name)} key={c.name}><img src={c.image} alt="" loading="lazy"/><div className="category-shade"/><div className="category-label"><h3>{c.name}</h3><p>{posts.filter(p=>p.category===c.name).length} posts</p></div></Link>)}</div></section><section><h2>Trending topics</h2><ol className="trending-list">{trending.map((t,i)=><li key={t.tag}><Link href={filterHref('q',`#${t.tag}`)}><span className="trend-index">{i+1}</span><span className="trend-name"><Hash size={16}/>{t.tag}</span><span className="trend-count">{i<3&&<TrendingUp size={13}/>} {t.count} interactions</span></Link></li>)}</ol></section><section><h2>Creators to know</h2><div className="creator-grid">{authors.map(a=><CreatorCard key={a.handle} author={a}/>)}</div></section></div>}</>;
}
function CreatorCard({author:a}:{author:Author}){return <Link className="creator-card" href={`/creator/${a.handle}`}><div className="author-line"><Avatar author={a}/><div className="author-info"><p className="author-name">{a.name}<Verified author={a}/></p><p>@{a.handle}</p></div></div><p className="creator-bio">{a.bio}</p><p className="creator-stats">{a.stats}</p></Link>;}
function Profile({handle}:{handle:string}){
 const notify=useContext(ToastContext),{user}=useContext(AuthContext);
 const [sharing,setSharing]=useState(false);
 const [override,setOverride]=useState<{handle:string;following:boolean;followers:number}|null>(null),[busy,setBusy]=useState(false);
 const {data,loading,error,reload}=useResource(()=>Promise.all([api.author(handle),api.authorPosts(handle)]),[handle,user?.id??null]);
 if(loading)return <Loading/>;
 if(error)return error.status===404?<Empty title="Creator not found" description="Explore Sauti to discover more creators." Icon={UsersRound}/>:<ErrorState error={error} reload={reload}/>;
 if(!data)return null;
 const [author,posts]=data, likes=posts.reduce((sum,p)=>sum+p.likes,0);
 const view=override&&override.handle===handle?override:{following:!!(user&&author.following),followers:author.followers};
 const toggleFollow=async()=>{if(!user){notify('Sign in to follow creators.');return;}const next=!view.following;setOverride({handle,following:next,followers:view.followers+(next?1:-1)});setBusy(true);try{const r=next?await api.follow(handle):await api.unfollow(handle);setOverride({handle,following:r.following,followers:r.followers});}catch(e){setOverride({handle,following:!next,followers:view.followers});notify(e instanceof ApiError?e.message:'We could not save your follow. Try again.');}finally{setBusy(false);}};
 const following=view.following;
 return <><Link className="button ghost back-link" href="/explore"><ArrowLeft size={16}/>Explore</Link><section className="profile-card"><div className="profile-cover">{author.cover&&<img src={author.cover} alt=""/>}<div/></div><div className="profile-content"><div className="profile-top"><Avatar author={author} large/><div className="profile-buttons"><button className="button secondary" onClick={()=>setSharing(true)} aria-label="Share profile"><Share2 size={16}/></button><button className={`button ${following?'secondary':'primary'}`} aria-pressed={following} disabled={busy} onClick={toggleFollow}>{following?<Check size={16}/>:<UserPlus size={16}/>} {following?'Following':'Follow'}</button></div></div><div><h1>{author.name}<Verified author={author}/></h1><p className="muted">@{handle}</p></div><p className="profile-bio">{author.bio}</p><div className="profile-meta"><span><MapPin size={15}/>{author.location}</span><span><CalendarDays size={15}/>Posting since November 2026</span></div><div className="profile-categories">{[...new Set(posts.map(p=>p.category))].map(c=><Link className="badge" key={c} href={filterHref('category',c??'')}>{c}</Link>)}</div><dl className="profile-stats">{[['Followers',format(view.followers)],['Posts',posts.length],['Likes',format(likes)]].map(([label,value])=><div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl></div></section><section className="profile-posts"><h2>Posts</h2><div className="feed">{posts.map(p=><PostCard key={p.id} post={p}/>)}</div></section>{sharing&&<ShareDialog title="Share profile" url={`${window.location.origin}/creator/${handle}`} close={()=>setSharing(false)}/>}</>;
}
function CommentsPanel({postId,onCount}:{postId:string;onCount:(count:number)=>void}){
 const notify=useContext(ToastContext),{user}=useContext(AuthContext);
 const {data,loading,error,reload}=useResource(()=>api.comments(postId),[postId,user?.id??null]);
 const [local,setLocal]=useState<PostComment[]|null>(null),[draft,setDraft]=useState(''),[busy,setBusy]=useState(false),[removing,setRemoving]=useState<number|null>(null);
 useEffect(()=>{setLocal(data);},[data]);
 const comments=local??[];
 const submit=async(e:React.FormEvent)=>{e.preventDefault();const body=draft.trim();if(!body||busy)return;setBusy(true);try{const r=await api.createComment(postId,body);setLocal([...comments,r.comment]);setDraft('');onCount(r.comments);}catch(err){notify(err instanceof ApiError?err.message:'We could not post your comment. Try again.');}finally{setBusy(false);}};
 const remove=async(id:number)=>{if(removing!==null)return;const previous=comments;setLocal(comments.filter(c=>c.id!==id));setRemoving(id);try{const r=await api.deleteComment(id);onCount(r.comments);}catch(err){setLocal(previous);notify(err instanceof ApiError?err.message:'We could not delete that comment. Try again.');}finally{setRemoving(null);}};
 return <section className="comments-section" aria-label="Comments">
  <div className="comments-heading"><h2>Comments</h2>{!loading&&!error&&<span className="muted">{format(comments.length)}</span>}</div>
  {loading&&comments.length===0&&<p className="muted">Loading comments…</p>}
  {error&&<div className="comments-error" role="alert"><p>{error.message}</p><button className="button secondary small" onClick={reload}>Try again</button></div>}
  {!error&&comments.length>0&&<ul className="comment-list">{comments.map(c=><li key={c.id} className="comment-item">
    <span className="avatar avatar-small" aria-hidden="true">{c.author.name.charAt(0)}</span>
    <div className="comment-content">
      <p className="comment-meta"><strong>{c.author.name}</strong><time dateTime={c.created_at}>{new Date(c.created_at).toLocaleDateString(undefined,{month:'short',day:'numeric',year:'numeric'})}</time></p>
      <p className="comment-text">{c.body}</p>
    </div>
    {user?.id===c.author.id&&<button className="icon-button comment-delete" aria-label="Delete your comment" disabled={removing===c.id} onClick={()=>remove(c.id)}><Trash2 size={14}/></button>}
  </li>)}</ul>}
  {!error&&!loading&&comments.length===0&&<p className="muted">No comments yet. Be the first to reply.</p>}
  {user?<form className="comment-composer" onSubmit={submit}>
    <textarea value={draft} onChange={e=>setDraft(e.target.value)} placeholder="Add a comment…" maxLength={1000} rows={2} aria-label="Add a comment" disabled={busy}/>
    <button className="button primary small" type="submit" disabled={busy||!draft.trim()}>{busy?'Posting…':'Comment'}</button>
  </form>:<p className="comment-signin muted"><Link href="/login">Sign in</Link> to join the conversation.</p>}
 </section>;
}
function PostDetail({id}:{id:string}){const {user}=useContext(AuthContext);const {data:p,loading,error,reload}=useResource(()=>api.post(id),[id,user?.id??null]);const [countOverride,setCountOverride]=useState<number|null>(null);useEffect(()=>{setCountOverride(null);},[p]);if(loading)return <Loading/>;if(error)return error.status===404?<Empty title="Post not found" description="This post is unavailable. Return to the feed to explore other stories." Icon={MessageCircle}/>:<ErrorState error={error} reload={reload}/>;if(!p)return null;const shown=countOverride===null?p:{...p,comments:countOverride};return <><Link className="button ghost back-link" href="/"><ArrowLeft size={16}/>Back to the feed</Link><PostCard post={shown} detail><CommentsPanel postId={p.id} onCount={setCountOverride}/></PostCard></>;}
function Empty({title,description,Icon}:{title:string;description:string;Icon:typeof Compass}){return <div className="empty-state"><div className="empty-header"><span className="empty-icon"><Icon size={24}/></span><h2>{title}</h2><p>{description}</p></div><Link className="button secondary" href="/">Back to the feed</Link></div>;}
function Loading(){return <div className="empty-state" role="status" aria-live="polite"><div className="empty-header"><span className="empty-icon"><Headphones size={24}/></span><h2>Loading</h2><p>Fetching the latest from Sauti.</p></div></div>;}
function ErrorState({error,reload}:{error:ApiError;reload:()=>void}){return <div className="empty-state" role="alert"><div className="empty-header"><span className="empty-icon"><X size={24}/></span><h2>Could not load this page</h2><p>{error.message}</p></div><button className="button secondary" onClick={reload}>Try again</button></div>;}
function Field({label,type='text',value,onChange,error,autoComplete}:{label:string;type?:string;value:string;onChange:(value:string)=>void;error?:string;autoComplete?:string}){return <label className="field"><span>{label}</span><input type={type} value={value} onChange={e=>onChange(e.target.value)} autoComplete={autoComplete} aria-invalid={error?'true':undefined}/>{error&&<em className="field-error">{error}</em>}</label>;}
function AuthPage({mode}:{mode:'login'|'register'}){
 const {user,signIn,signOut}=useContext(AuthContext), notify=useContext(ToastContext);
 const [name,setName]=useState(''),[email,setEmail]=useState(''),[password,setPassword]=useState(''),[confirm,setConfirm]=useState('');
 const [fields,setFields]=useState<Record<string,string>>({}),[formError,setFormError]=useState(''),[busy,setBusy]=useState(false);
 const registering=mode==='register';
 const submit=async(e:React.FormEvent)=>{e.preventDefault();setBusy(true);setFields({});setFormError('');try{const session=registering?await api.register({name,email,password,password_confirmation:confirm}):await api.login({email,password});signIn(session.token,session.user);notify(registering?'Account created — welcome to Sauti':'Signed in');navigate('/');}catch(error){if(error instanceof ApiError){const fieldErrors=error.fields??{};setFields(fieldErrors);setFormError(Object.keys(fieldErrors).length?'':error.message);}else{setFormError('Something went wrong. Please try again.');}}finally{setBusy(false);}};
 if(user)return <><PageHeading title="Your account" eyebrow="Signed in"/><div className="empty-state"><div className="empty-header"><span className="empty-icon"><UserRound size={24}/></span><h2>Signed in as {user.name}</h2><p>{user.email}</p></div><button className="button secondary" onClick={signOut}>Sign out</button></div></>;
 return <><PageHeading title={registering?'Create account':'Sign in'} eyebrow={registering?'Join Sauti':'Welcome back'} subtitle={registering?'Accounts keep your likes and follows across devices.':'Sign in to pick up where you left off.'}/><form className="auth-form" onSubmit={submit} noValidate>{formError&&<p className="form-error" role="alert">{formError}</p>}{registering&&<Field label="Name" value={name} onChange={setName} error={fields.name} autoComplete="name"/>}<Field label="Email" type="email" value={email} onChange={setEmail} error={fields.email} autoComplete="email"/><Field label="Password" type="password" value={password} onChange={setPassword} error={fields.password} autoComplete={registering?'new-password':'current-password'}/>{registering&&<Field label="Confirm password" type="password" value={confirm} onChange={setConfirm} error={fields.password_confirmation} autoComplete="new-password"/>}<button className="button primary full" type="submit" disabled={busy}>{busy?'Working…':registering?'Create account':'Sign in'}</button></form><p className="auth-switch">{registering?<>Already have an account? <Link href="/login">Sign in</Link></>:<>New to Sauti? <Link href="/register">Create an account</Link></>}</p></>;
}
const composeKinds=[{key:'text',label:'Text',Icon:MessageCircle},{key:'image',label:'Photo',Icon:ImageIcon},{key:'audio',label:'Audio',Icon:Headphones},{key:'video',label:'Video',Icon:Video}] as const;
function CreatePage(){
 const notify=useContext(ToastContext),{user}=useContext(AuthContext);
 const {data:categoryData}=useResource(()=>api.categories(),[]);
 const [kind,setKind]=useState<'text'|'image'|'audio'|'video'>('text');
 const [body,setBody]=useState(''),[title,setTitle]=useState(''),[category,setCategory]=useState(''),[tags,setTags]=useState(''),[file,setFile]=useState<File|null>(null);
 const [fields,setFields]=useState<Record<string,string>>({}),[formError,setFormError]=useState(''),[busy,setBusy]=useState(false);
 const submit=async(e:React.FormEvent)=>{
  e.preventDefault();
  const text=body.trim();
  if(!text||busy)return;
  setBusy(true);setFields({});setFormError('');
  try{
   let media:string|undefined;
   if(kind!=='text'){
    if(!file){setFormError(`Choose ${kind==='image'?'a photo':kind==='audio'?'an audio file':'a video file'} to attach.`);setBusy(false);return;}
    media=(await api.upload(file,kind)).url;
   }
   const tagList=tags.split(/[\s,]+/).map(t=>t.replace(/^#/,'').trim().toLowerCase()).filter(Boolean).slice(0,6);
   const post=await api.createPost({body:text,kind,category:category||undefined,title:kind==='text'?undefined:title.trim()||undefined,tags:tagList,media});
   notify('Published — your post is live');
   navigate(`/post/${post.id}`);
  }catch(err){
   if(err instanceof ApiError){const fieldErrors=err.fields??{};setFields(fieldErrors);setFormError(Object.keys(fieldErrors).length?'':err.message);}
   else{setFormError('Something went wrong. Please try again.');}
  }finally{setBusy(false);}
 };
 const heading=<PageHeading title="Create a post" eyebrow="Share your voice" subtitle="Text, photos, video, and audio — published straight to your feed."/>;
 if(!user)return <>{heading}<div className="empty-state"><div className="empty-header"><span className="empty-icon"><SquarePlus size={24}/></span><h2>Sign in to publish</h2><p>Create an account to share your voice with everyone on Sauti.</p></div><Link className="button primary" href="/login">Sign in</Link></div></>;
 const accept=kind==='image'?'image/*':kind==='audio'?'audio/*':kind==='video'?'video/*':undefined;
 return <>{heading}<form className="composer" onSubmit={submit} noValidate>
  {formError&&<p className="form-error" role="alert">{formError}</p>}
  <div className="kind-switch" role="radiogroup" aria-label="Post type">{composeKinds.map(({key,label,Icon})=><button type="button" key={key} role="radio" aria-checked={kind===key} className={`kind-chip${kind===key?' active':''}`} onClick={()=>{setKind(key);setFile(null);}}><Icon size={15}/>{label}</button>)}</div>
  <label className="field"><span>{kind==='text'?'What is happening?':'Caption'}</span><textarea value={body} onChange={e=>setBody(e.target.value)} rows={kind==='text'?5:3} maxLength={5000} placeholder="Share your voice…" aria-invalid={fields.body?'true':undefined}/>{fields.body&&<em className="field-error">{fields.body}</em>}</label>
  {(kind==='audio'||kind==='video')&&<label className="field"><span>Title</span><input type="text" value={title} onChange={e=>setTitle(e.target.value)} maxLength={200} placeholder={kind==='audio'?'Name this track':'Name this video'} aria-invalid={fields.title?'true':undefined}/>{fields.title&&<em className="field-error">{fields.title}</em>}</label>}
  <div className="composer-row">
   <label className="field"><span>Category</span><select value={category} onChange={e=>setCategory(e.target.value)} aria-invalid={fields.category?'true':undefined}><option value="">No category</option>{(categoryData??[]).map(c=><option key={c.name} value={c.name}>{c.name}</option>)}</select>{fields.category&&<em className="field-error">{fields.category}</em>}</label>
   <label className="field"><span>Tags</span><input type="text" value={tags} onChange={e=>setTags(e.target.value)} placeholder="sunset, kenya" aria-invalid={fields.tags?'true':undefined}/>{fields.tags&&<em className="field-error">{fields.tags}</em>}</label>
  </div>
  {kind!=='text'&&<label className="field"><span>{kind==='image'?'Photo':kind==='audio'?'Audio file':'Video file'}</span><input type="file" accept={accept} onChange={e=>{setFile(e.target.files?.[0]??null);setFormError('');}}/>{file&&<span className="file-chip">{file.name}</span>}{fields.file&&<em className="field-error">{fields.file}</em>}</label>}
  {fields.media&&<em className="field-error">{fields.media}</em>}
  <div className="composer-actions"><Link className="button ghost" href="/">Cancel</Link><button className="button primary" type="submit" disabled={busy||!body.trim()}><Send size={15}/>{busy?'Publishing…':'Publish'}</button></div>
 </form></>;
}
function Placeholder({info}:{info:typeof placeholders[keyof typeof placeholders]}){return <><PageHeading title={info.title} subtitle={info.subtitle}/><Empty title={info.heading} description={info.description} Icon={info.Icon}/></>;}
function ShareDialog({title,url,close}:{title:string;url:string;close:()=>void}){
 const notify=useContext(ToastContext), [copied,setCopied]=useState(false);
 useEffect(()=>{const previous=document.activeElement as HTMLElement|null;const dialog=document.getElementById('share-dialog') as HTMLDialogElement;dialog.showModal();const onCancel=(e:Event)=>{e.preventDefault();close();};dialog.addEventListener('cancel',onCancel);return()=>{dialog.removeEventListener('cancel',onCancel);dialog.close();previous?.focus();};},[close]);
 async function copy(){try{await navigator.clipboard.writeText(url);setCopied(true);notify('Link copied');}catch{notify('Select the link and copy it to share.');}}
 return <dialog id="share-dialog" className="share-dialog" aria-labelledby="share-title" onClick={e=>{if(e.target===e.currentTarget)close();}}><div className="dialog-header"><h2 id="share-title">{title}</h2><button className="icon-button" aria-label="Close share dialog" onClick={close}><X size={20}/></button></div><p className="muted">Send this link to someone who should see it.</p><label className="share-url"><LinkIcon size={18}/><input aria-label="Share link" value={url} readOnly onFocus={e=>e.target.select()}/></label><button className="button primary full" onClick={copy}>{copied?<Check size={16}/>:<Copy size={16}/>} {copied?'Copied':'Copy link'}</button>{!!navigator.share&&<button className="button secondary full" onClick={async()=>{try{await navigator.share({title:'Sauti',url});}catch{}}}><ExternalLink size={16}/>Share with an app</button>}</dialog>;
}
createRoot(document.getElementById('root')!).render(<React.StrictMode><App/></React.StrictMode>);
