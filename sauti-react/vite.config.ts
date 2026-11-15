import { defineConfig } from 'vite';

/* Set VITE_API_URL=/api when running behind a tunnel: the dev server proxies
   /api to the local Laravel instance, so the shared link needs only one URL
   and no CORS configuration. */
export default defineConfig({
  server: {
    host: '127.0.0.1',
    port: 5190,
    strictPort: true,
    allowedHosts: true,
    proxy: {
      '/api': {
        target: 'http://127.0.0.1:8001',
        changeOrigin: true,
      },
    },
  },
});
