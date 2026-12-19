# DAD-PROJECT

Online multiplayer **Checkers** platform — Distributed Applications Development project (2026/27).

## Architecture

```
/DAD-PROJECT/           ← monorepo root
├── api/                ← Laravel REST API      (port 8000, SQLite)
├── frontend/           ← Vue 3 SPA             (port 5173)
├── websockets/         ← Node.js + Socket.IO   (port 3000)
├── docker/             ← local gateway config (mirrors the ingress)
├── k8s/                ← Kubernetes manifests and deployment guide
└── docs/               ← project statement and game rules
```

## Getting started

Each component runs in its own terminal.

### API (Laravel)

```sh
cd api
composer install
cp .env.example .env        # Windows: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

- Homepage: http://localhost:8000
- Metadata: http://localhost:8000/api/metadata

### WebSocket server (Node.js)

```sh
cd websockets
npm install
cp .env.example .env     # Windows: Copy-Item .env.example .env
npm run dev
```

The `.env` tells the server where the Laravel API lives (`API_URL`) so it can
verify Sanctum tokens during the Socket.IO handshake. Without it the authenticated
handshake fails and the browser keeps reconnecting.

### Frontend (Vue.js)

```sh
cd frontend
npm install
npm run dev
```

- App: http://localhost:5173
- About page: http://localhost:5173/about

The SPA calls relative paths (`/api` and `/socket.io`). In development, Vite proxies
them to the API and WebSocket servers, so no CORS configuration or hardcoded URLs are
needed.

## Docker Compose (full stack)

A local deployment that mirrors the Kubernetes routing:

```sh
docker compose up --build
```

- App: http://localhost:8080
- API: http://localhost:8080/api/metadata
- Health checks: `/health` on the WebSocket and frontend containers

Requires `api/.env` with a valid `APP_KEY` (see the API setup above). The SQLite file
is stored in the `dad-sqlite` volume and seeded once on first start.

## Deploy to Kubernetes

See [`k8s/README.md`](k8s/README.md) for build/push commands, secrets, manifests and
verification steps.

## Notes

- The API uses SQLite (`api/database/database.sqlite`); no external database server is required.
- `.env`, `vendor/`, `node_modules/` and `*.sqlite*` are git-ignored, so a fresh clone needs the steps above.
- Default seeded users are defined explicitly in `api/database/seeders/DatabaseSeeder.php`
  (`test@example.com` with password `admin` plus 10 demo users with password `password`). The seeder is
  idempotent (`firstOrCreate`) and needs no factories, so it also runs in the production
  image, which is built with `composer install --no-dev`.
