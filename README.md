# CodeLingo

A gamified web platform for learning programming (Java, version 1) with sandboxed,
test-based code checking and AI hints. HND Software Engineering 2026.1F, NIBM Colombo.

## Requirements

- Git, VS Code
- Node.js LTS (20.19+ or 22.12+)
- XAMPP with PHP 8.2 or newer (Apache + MariaDB)
- Composer
- Docker Desktop (only needed from Phase 5)

## First-time setup (each teammate)

1. Clone the repo with GitHub Desktop.
2. Backend:
   ```
   cd backend
   composer install
   copy .env.example .env
   ```
3. Apache: add the virtual host from `docs/apache-vhost.md` (port 8088) to
   XAMPP's `httpd-vhosts.conf`, then restart Apache.
4. Frontend:
   ```
   cd frontend
   npm install
   ```

## Daily development

1. Start **Apache** (and MySQL when needed) in the XAMPP Control Panel.
2. In `frontend/`, run `npm run dev` and open http://localhost:5173
3. API check: http://127.0.0.1:8088/api/health

## Tests

```
cd backend
composer test
```

## Project layout

- `frontend/` React + Vite app
- `backend/` PHP API (`public/index.php` is the front controller)
- `database/` schema and seed SQL
- `docs/` proposal, diagrams, test reports

## Rules

- Never commit `.env` files or secrets.
- Learner code is never run on the web server (a sandbox does that, from Phase 5).