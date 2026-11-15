# Skill-Up React frontend

A React and TypeScript recreation of https://no-changes-997422.onhercules.app/ using Vite. The layout, typography, colors, sample posts, Explore categories, creator profiles, media cards, and responsive navigation follow the supplied reference.

The product is **Skill-Up**; the repository and API keep the historical `sauti` code-name (packages, `sauti-*` localStorage keys, `/api` paths). The brand canvas is green in both themes, with a single teal-green accent (`--trust`) reserved for captured/saved provenance.

## Run locally

The frontend needs the Skill-Up API running. In one terminal:

```sh
cd ../sauti-api
composer install
php artisan migrate --seed
php artisan serve            # http://127.0.0.1:8000
```

In another:

```sh
npm install
npm run dev                  # Vite prints the URL (http://127.0.0.1:5173 when that port is free)
```

The API base URL defaults to `http://127.0.0.1:8000/api` and can be overridden
with `VITE_API_URL` in a `.env.local` file. If the API is unreachable the app
shows an error state with a retry button; it never falls back to bundled data.

## Validate and build

```sh
npm run check
npm run build
npm run preview
```

## Scope

- Home feed with sample content, credited reposts, image/audio/video players, and load more.
- Explore with category and keyword filters, trending topics, and creators.
- Creator profiles and post details.
- Light/dark themes, accessible share dialogs, copyable links.
- Accounts: `/register` and `/login` pages backed by the API's Sanctum tokens. The token lives in `localStorage` (`sauti-token`) and is sent as `Authorization: Bearer` on every request; the profile is cached in `sauti-user`. A 401 clears the session and returns you to the signed-out state, sign-out revokes the token server-side, and validation errors appear inline per field.
- Likes and follows persist on the server: the heart on a post and the Follow button on a profile call the API, update the displayed count optimistically, and roll back with a toast on failure. Signed-out visitors see a "Sign in to like posts." / "Sign in to follow creators." prompt instead of a browser-only toggle. Feed and profile queries refresh when the signed-in user changes so `liked`/`following` flags stay correct.
- Comments on post details are live: the panel lists a post's comments (seeded to match the displayed count), signed-in visitors post through the composer, and authors can delete their own comments — list, badge count, and server move together, with optimistic updates and rollback toasts. Signed-out visitors get a "Sign in to join the conversation." prompt, and comment fetches retry with an inline error state.
- Publishing works end to end: `/create` composes text, photo, audio, and video posts — pick a type, attach a file (uploaded to the API and stored locally), choose a category and tags — then publishes and opens the new post. The first publish mints the user's creator profile. Signed-out visitors get a sign-in prompt; validation errors appear inline per field.
- Communities, Downloader, Library, Notifications, and Settings preserve the reference's coming-soon screens.
- No server persistence for reposting, downloader, AI processing, or community backend is represented as complete.
- Sample images and fonts are bundled locally; sample audio and video playback still uses the external sources from the reference.
- Posts, creators, categories, and trending topics are served by the companion Laravel API in `../sauti-api` (see `src/api.ts`). `src/data.json` is the historical export of that dataset and is no longer imported by the app; the live copy used for seeding is `../sauti-api/database/seeders/data.json`.

## Structure

- `src/main.tsx`: components, client routing (including the `/login` and `/register` auth pages), the post composer on `/create`, the comments panel on post details, and frontend interactions.
- `src/api.ts`: API client, response types, bearer-token storage (`tokenStore`), `ApiError` with per-field validation messages, like/follow toggles, comment read/create/delete, post publishing with media uploads, and the `useResource` loading/error hook.
- `src/styles.css`: reference-matched design tokens and responsive styles.
- `src/data.json`: historical reference export, no longer imported (see Scope).
- `public/fonts`, `public/images`: local visual assets.
- `scripts/import-reference.mjs`: optional one-time extraction helper; requires the reference HTML snapshots, which are excluded from source delivery.

Production static hosting must serve `index.html` for application routes such as `/explore`, `/post/:id`, and `/creator/:handle`. Do not apply that fallback to missing assets.
