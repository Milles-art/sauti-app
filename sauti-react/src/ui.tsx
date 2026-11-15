import React, { createContext, useSyncExternalStore } from 'react';
import { Headphones, X, type LucideIcon } from 'lucide-react';
import { ApiError, type User } from './api';

/* Shared primitives used by every screen. Keeping them here lets new pages
   (Library, Downloader) reuse the same routing, toasts and auth context
   without importing from main.tsx. */

export const getLocation = () => window.location.pathname + window.location.search;

export function navigate(href: string) {
  if (getLocation() === href) return;
  history.pushState(null, '', href);
  window.dispatchEvent(new PopStateEvent('popstate'));
  window.scrollTo({ top: 0, behavior: 'instant' });
}

export function Link({ href, children, onClick, ...props }: React.AnchorHTMLAttributes<HTMLAnchorElement> & { href: string }) {
  return (
    <a
      href={href}
      {...props}
      onClick={(e) => {
        onClick?.(e);
        if (!e.defaultPrevented && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey && e.button === 0 && !props.target && href.startsWith('/')) {
          e.preventDefault();
          navigate(href);
        }
      }}
    >
      {children}
    </a>
  );
}

export function useLocation() {
  return useSyncExternalStore(
    (cb) => {
      window.addEventListener('popstate', cb);
      return () => window.removeEventListener('popstate', cb);
    },
    getLocation,
  );
}

export type AuthValue = { user: User | null; signIn: (token: string, user: User) => void; signOut: () => void };

export const ToastContext = createContext<(message: string) => void>(() => {});

export const AuthContext = createContext<AuthValue>({ user: null, signIn: () => {}, signOut: () => {} });

export const format = (n: number) => (n >= 1000 ? `${(n / 1000).toFixed(1).replace(/\.0$/, '')}K` : String(n));

export function PageHeading({ title, eyebrow, subtitle, children }: { title: string; eyebrow?: string; subtitle?: string; children?: React.ReactNode }) {
  return (
    <header className="page-heading">
      <div>
        {eyebrow && <p className="eyebrow">{eyebrow}</p>}
        <h1>{title}</h1>
        {subtitle && <p className="subtitle">{subtitle}</p>}
      </div>
      {children}
    </header>
  );
}

export function Empty({ title, description, Icon }: { title: string; description: string; Icon: LucideIcon }) {
  return (
    <div className="empty-state">
      <div className="empty-header">
        <span className="empty-icon">
          <Icon size={24} />
        </span>
        <h2>{title}</h2>
        <p>{description}</p>
      </div>
      <Link className="button secondary" href="/">
        Back to the feed
      </Link>
    </div>
  );
}

export function Loading() {
  return (
    <div className="empty-state" role="status" aria-live="polite">
      <div className="empty-header">
        <span className="empty-icon">
          <Headphones size={24} />
        </span>
        <h2>Loading</h2>
        <p>Fetching the latest from Skill-Up.</p>
      </div>
    </div>
  );
}

export function ErrorState({ error, reload }: { error: ApiError; reload: () => void }) {
  return (
    <div className="empty-state" role="alert">
      <div className="empty-header">
        <span className="empty-icon">
          <X size={24} />
        </span>
        <h2>Could not load this page</h2>
        <p>{error.message}</p>
      </div>
      <button className="button secondary" onClick={reload}>
        Try again
      </button>
    </div>
  );
}
