# DAD-PROJECT

Online multiplayer **Checkers** platform — Distributed Applications Development project (2026/27).

## Architecture

```
/DAD-PROJECT/           ← monorepo root
├── api/                ← Laravel REST API      (port 8000, SQLite)
├── frontend/           ← Vue 3 SPA             (port 5173)
├── websockets/         ← Node.js + Socket.IO   (port 3000)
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
npm run dev
```

### Frontend (Vue.js)

```sh
cd frontend
npm install
npm run dev
```

- App: http://localhost:5173
- About page: http://localhost:5173/about

## Notes

- The API uses SQLite (`api/database/database.sqlite`); no external database server is required.
- `.env`, `vendor/`, `node_modules/` and `*.sqlite*` are git-ignored, so a fresh clone needs the steps above.
- Default seeded users come from `api/database/seeders/DatabaseSeeder.php` (10 random users + `test@example.com`).
