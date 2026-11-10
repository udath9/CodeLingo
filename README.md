# CodeLingo

A gamified web platform for learning programming (Java, version 1) with sandboxed,
test-based code checking and AI hints. HND Software Engineering 2026.1F, NIBM Colombo.

## Requirements

- Git, VS Code
- Node.js LTS (20.19+ or 22.12+)
- XAMPP with PHP 8.2 or newer (Apache + MariaDB)
- Composer
- Docker Desktop (only needed from the code-runner phase)

## First-time setup (each teammate)

1. Clone the repo with GitHub Desktop.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Database (run in Command Prompt from the repo root, replacing the mysql path if needed):
   ```
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < database\create_db.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 codelingo < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 codelingo < database\seed.sql
   ```
4. Backend:
   ```
   cd backend
   composer install
   copy .env.example .env
   ```
5. Apache: add the virtual host from `docs/apache-vhost.md` (port 8088), then restart Apache.
6. Frontend:
   ```
   cd frontend
   npm install
   ```

## Daily development

1. Start Apache and MySQL in XAMPP.
2. In `frontend/`, run `npm run dev` and open http://localhost:5173
3. API check: http://127.0.0.1:8088/api/health

## Test accounts (development only)

All use the password `CodeLingo-dev-1`:
`admin@codelingo.local`, `instructor@codelingo.local`, `learner@codelingo.local`

## Tests

```
cd backend
composer test                              # unit tests
cd ..
node backend\tests\api\auth-smoke.mjs      # API smoke test (Apache + MySQL running)
```

## Project layout

- `frontend/` React + Vite app
- `backend/` PHP API (`public/index.php` is the front controller)
- `database/` schema and seed SQL
- `docs/` proposal, diagrams, test reports

## Rules

- Never commit `.env` files or secrets.
- Learner code is never run on the web server (a sandbox does that, from the code-runner phase).
- Every API endpoint checks the user's role on the server.