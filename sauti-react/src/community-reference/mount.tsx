import { createRoot } from 'react-dom/client';
import App from './App';
import Live from './Live';
import './reference.css';

let activeRoot: ReturnType<typeof createRoot> | null = null;

export function mountCommunityReference(path: string): () => void {
  const container = document.createElement('div');
  container.className = 'community-app';
  document.body.replaceChildren(container);
  document.body.dataset.route = '/communities';
  document.title = 'Communities | Madini';

  const root = createRoot(container);
  activeRoot = root;
  const matchedRoom = path.match(/^\/communities\/(\d+)$/);
  root.render(path === '/communities' || path === '/communities/reference' ? <App /> : <Live roomId={matchedRoom ? Number(matchedRoom[1]) : undefined} directory={path === '/communities/explore'} />);

  return () => {
    if (activeRoot === root) activeRoot = null;
    root.unmount();
  };
}
