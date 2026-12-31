# Business Management System

- `backend/`: Laravel 13 API (prefix `/api/v1`). `frontend/`: Next.js 16, UI only (read `frontend/AGENTS.md`).
- Composer is `composer.bat` in Git Bash.
- MySQL: `docker compose --env-file backend/.env up -d --wait`
- Backend: `php artisan serve`, `php artisan test`, `vendor/bin/pint --test`
- Frontend: `npm run dev`, `npm run lint`, `npm run build`, then `npx tsc --noEmit`
- Frontend runs on http://localhost:3001, API on http://localhost:8000. Use `localhost`, not `127.0.0.1`, so Sanctum cookies work.
- First account: `php artisan db:seed` then `php artisan app:create-super-admin`.
- npm installs: only versions at least 7 days old (`npm install --before=<date>`).
- No DTOs. Money is DECIMAL, never float. No destructive database operations without approval.
- Currency: Malaysian ringgit (MYR, shown as `RM`), single currency, 2 decimals.
- This machine: PHP 8.4 is the winget package (open a new terminal for PATH); Composer is `php ~/bin/composer.phar`, not `composer.bat`.
