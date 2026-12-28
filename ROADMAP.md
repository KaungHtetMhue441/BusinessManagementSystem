# Business Management System — Phase-by-phase Roadmap

နောက်ဆုံး update: Phase 8–11 ပြီး — user browser check ပဲ လက်ကျန်။

**Stack:** Laravel 13 (API `/api/v1`) · Next.js 16 (`frontend`, port **3001**) · MySQL 8.4.6 (Docker) · Sanctum SPA cookie auth · Spatie Permission
**Decisions:** ငွေကြေး **MYR (RM, ဒသမ ၂ နေရာ)** · အချိန်ဇုန် **Asia/Kuala_Lumpur** · **Tax မကောက်** (receipt မှာ `Tax RM 0.00`) · ကုန်ကြမ်း **weighted average cost** · stock **အနုတ်မရ** · money/data **append-only + reversal** · user **ဖျက်မနည်း inactive သာ** · အကြွေး **oldest-debt-first** ပြန်ဆပ်

**Server ဖွင့်နည်း**

```sh
docker compose --env-file backend/.env up -d --wait   # MySQL (Docker Desktop အရင်ဖွင့်)
cd backend && php artisan serve                        # API → http://localhost:8000
cd frontend && npm run dev                             # UI → http://localhost:3001
```

**စစ်နည်း:** `php artisan test` (SQLite :memory:) · `vendor/bin/pint --format agent` · `npm run lint` · `npx tsc --noEmit` · `npm run build`

---

## Phase 1 — Scaffolding ✅

- Laravel 13 backend + Next.js 16 frontend (port 3001 — 3000 က Jewellery ERP)
- Docker `mysql:8.4.6` (8.4 tag corrupt; pinned version)
- `frontend/lib/api.ts` — fetch wrapper, credentials, CSRF, stale-token retry
- Hand-written UI primitives (shadcn registry timeout ကြောင့်): button, input, modal, select-field, action-form, pager

## Phase 2 — Database ✅

- Users/roles/customers/products/units/purchases/inventory/orders/payments/restaurant/KTV tables
- Money `DECIMAL(15,2)`, qty `DECIMAL(15,3)`, unit cost `DECIMAL(15,4)`; `App\Support\Decimal`
- Append-only ledgers (`debt_transactions`, `stock_movements`, `product_price_histories`, `audit_logs`, payments) — `AppendOnly` concern က update/delete ကို model level တွင် တား
- Cached balances (`customers.debt_balance`, `inventory_balances`) — row lock + same transaction
- `document_sequences` — `C-00001`, `P-00001` စသည့် နံပါတ်များ
- Payments `direction` CHECK (in/out) — MySQL migration `150007`
- `orders.tax` column (150010) — tax မကောက်ဘဲ `0.00` ပြရန်

## Phase 3 — Auth + RBAC ✅

- Sanctum SPA cookie flow (CSRF cookie → login → session), `credentials: include`
- Roles: SUPER_ADMIN, ADMIN, MANAGER, CASHIER, STAFF, ACCOUNTANT — `RoleSeeder` (rerun = reset)
- `App\Enums\Permission` — 52 permissions; role assignment မှာ "ကိုယ်မှာရှိတဲ့ permission မျှသာ ပေးနိုင်"
- လုံခြုံရေး: inactive/suspended login တား + session ဖြတ် (`EnsureUserIsActive`), self role/status change တား, last active Super Admin ကာကွယ် (lock + race fix), login rate-limit (IP 20/min + account 5), login/logout audit
- Frontend: `auth-provider`, login page, dashboard shell, forbidden state, `error.tsx`
- `php artisan app:create-super-admin` — ပထမဆုံး admin ဖန်တီးရန် (seed user မထည့်ထား)

## Phase 4 — Dashboard shell ✅

- Sidebar (Business / Sales / Stock / Management), permission-based menu hide/show
- Mobile: ☰ drawer; current page highlight; placeholder pages (phase ပြထား)
- Dashboard cards (data placeholders)

## Phase 5 — Users & Roles ✅

- **Users:** ဖန်တီး/ရှာ/အမည်+email ပြင်/role ပေး/active-inactive/password reset → user ချက်ချင်း logout
- **Roles:** permission checkbox, role အသစ်ထည့် (e.g. `WAITER`), ကိုယ်ထည့် role ဖျက်; SUPER_ADMIN role ပြင်/ဖျက်တား
- **My account:** ကိုယ့် password ပြောင်း
- Permission မတတ်နိုင်တဲ့ grant တား; tests 35/35

## Phase 6 — Customers & Debt ✅

- Customer CRUD + search + inactive; `C-00001` code
- **Credit limit** (Admin/SA သာ ပြင်) · **အကြွေးဟောင်း** (Admin/SA၊ limit ကျော်လည်း ထည့်လို့ရ)
- **Receive payment** (Cash/Bank/QR/Card) → oldest debt first; overpayment reject; idempotency_key
- **Reverse** payment/debt — မူရင်းမပျက်၊ offsetting row (Manager/Admin)
- Debt history အပြည့်အစုံ + running balance; KL timezone formatting (`lib/format.ts`)
- **လောလောဆယ် မပါ:** statement print/export

## Phase 7 — Products / Inventory / Purchases ✅

- Categories, products (barcode, base unit, selling price + price history), **pack units** (1 case = 24 can)
- **Purchases:** supplier CRUD-lite, draft → **receive** (stock တိုး; double-receive တား; archived product block) → cancel
- **Inventory:** balances, avg cost, stock value, **usage** (raw materials), **adjust** (+/- ဘယ်သူ/ဘာကြောင့်)
- Menu item = stock မမှတ်တမ်း; goods/raw_materials မှတ်တမ်း
- Concurrency: stock deduction အနုတ်မဖြစ်စေ (MySQL verified); lock order = ascending product id
- **လောလောဆယ် မပါ:** supplier return (Adjust stock သုံး), category/supplier ပြင်တဲ့ screen, low-stock alert

## Phase 8 — Orders & Payments 🔨 လက်ရှိ

**Backend ✅ (tests 55/55)**
- `OrderService` — create/update open order (items, unit, qty → server-side price), discount (`orders.discount`), cancel, **void** (stock/ငွေ/အကြွေး အားလုံး ပြန်)
- `CheckoutService` — split payments, overpay reject, `credit_amount` → customer debt (limit check)
- `CreditApprovalService` — limit ကျော် → pending approval → Admin/SA approve/reject → used/expired
- `PaymentService` — supplier payments + reversal; receipt numbers
- `OrderController`, `CreditApprovalController`, `PaymentController`, `/payment-methods`, `/payments?date=`

**Frontend ✅ (code done, browser မစစ်ရသေး)**
- `/dashboard/orders` — list + status filter + **credit approval banner** (Admin/SA)
- `/dashboard/orders/new`, `/dashboard/orders/[id]` — product picker + cart + customer + discount + checkout dialog (split pay, cash received → change, credit) + receipt (`Tax RM 0.00`) + print + void/cancel
- `/dashboard/payments` — daily payments + per-method net totals
- Purchase dialog → **supplier payment** + reversal

**ကျန်တာ**
- [x] MySQL concurrency check — double-complete ကို တစ်ခုပဲ အောင် (probe 1)၊ decide race ကို တစ်ကြိမ်ပဲ ဆုံးဖြတ် (probe 2)
- [x] Live API run — order → pay → receipt → void; over-limit → approve → complete → repay (18+12 PASS)
- [ ] **Browser check (user):** Ctrl+F5 → New order → items → Take payment → receipt/print/credit flow

## Phase 9 — Restaurant ✅ (code ပြီး၊ browser check လက်ကျန်)

- [x] `restaurant_tables` — label, seats, is_active; occupied = open dine-in order (generated `open_table_id` unique)
  - `orders.restaurant_table_id` FK + `table_label` snapshot သုံး (decided)
- [x] Table grid UI — occupied = red border + order link, free = "Open order" → `/orders/new?type=dine_in&table=N`
- [x] Dine-in flow — busy table reject, move table, checkout/cancel က table လွတ်; board eager-load bug fix
- [ ] (optional) Item status: sent → served; kitchen/bar ticket print
- [x] Table move (update order) · merge မပါ · order ပိတ်ချိန် table auto-free
- Permissions: `restaurant.*` enum ထဲမှာ ရှိပြီး — table manage permission သုံးရန်

## Phase 10 — KTV ✅ (code ပြီး၊ browser check လက်ကျန်)

- [x] `ktv_rooms` — name + hourly_rate + status (available/occupied/cleaning/maintenance)
- [x] `ktv_sessions` — session = order တစ်ခု · open → companion add/void → switch room → close (room_charge lines) → normal checkout
- [x] Room/companion = order_items line_type · minute-based billing (rate/60, ceil) · `open_room_id`/`open_session_id` generated unique
- [x] Room board — occupied = red + order link, Session dialog (companions, switch, close & bill)
- Permissions: `ktv.*`

## Phase 11 — Grocery / POS ✅ (code ပြီး၊ browser check လက်ကျန်)

- [x] Barcode scan → Enter = `?barcode=` exact match → auto-add; product search က barcode ပါ လှ
- [x] Enter = add · qty `DECIMAL(15,3)` ready · autofocus search box
- [x] POS screen — editor → checkout → receipt + print (print:hidden chrome) · held/open retail orders chips
- [x] Held orders — open retail sales list link to order screen

## Phase 12 — Reports ✅ (code ပြီး — browser check လိုအပ်)

- [x] Daily sales summary — `/reports/daily-sales?date=` — orders/gross/discount/net/paid/credit, by_area, collected by method, paid_out, voids
- [x] Product sales report — `/reports/product-sales?from=&to=` — qty, revenue; cost+margin က `reports.view_financial` ရှိမှသာ
- [x] Debt aging — `/reports/debt-aging` — customer × 0–30/31–60/61–90/90+ buckets
- [x] Stock valuation — `/reports/stock-valuation` — qty × avg cost = value
- [x] Purchases by supplier / period — `/reports/purchases?from=&to=`
- [x] Audit logs — `/audit-logs?date=&action=&page=` — `reports.view_audit_logs` permission (Manager မပါ)
- Frontend: `/dashboard/reports` (section ၅ ခု), `/dashboard/audit-logs` (date/action filter + pagination)
- Tests: `ReportTest` 5 ခု → စုစုပေါင်း **72/72**; live probe endpoint ၆ ခု 200 ✓
- [x] Export CSV — report တိုင်းမှာ `?export=1` (`reports.export` permission လို) — CSV သီးသန့်; PDF က package အသစ်လို
- [x] Stock movements report — `/reports/stock-movements?from=&to=&product_id=` — in/out စာရင်း ၅၀၀ ခု + စုစုပေါင်း
- [ ] Browser check — user

## Phase 13 — Hardening & Deployment 🔶 (အချို့ ပြီး)

- [x] `git init` + initial commit — commit `caddfc0` (345 files)
- [x] `composer audit` ပြန်စစ် — advisory မတွေ့
- [x] Backup plan — `backup-db.sh` root မှာ; mysqldump → `backups/*.sql.gz` (schedule က သင်ကိုယ်တိုင် — Task Scheduler/backup disk)
- [x] Failed login audit log — `auth.login_failed` (unknown email: subject id 0), `auth.login_denied` (inactive account)
- [x] `backend/AGENTS.md` — pre-Boost text ဖျက်ပြီး CLAUDE.md guidelines နဲ့ ပြည့်
- [ ] Test data ရှင်း (စမ်းသပ် customers/products/orders) — DB က probe အကုန်ရှင်းပြီး၊ `NAY HLAING` customer က သင့် data
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS — deploy အစလုပ်ချိန်
- [ ] Domain plan — frontend/backend parent domain တစ်ခု (`SESSION_DOMAIN`)
- [ ] (optional) MySQL test database — SQLite test က CHECK constraints မစစ်နိုင်
- [ ] (optional) Frontend tests မရှိသေး

## လက်ကျန် ပြင်ဆင်ချက်များ (cross-phase)

- [x] ယာယီ `e2e-cashier@example.test` ဖျက်ပြီး (Demo Cashier နဲ့ အစားထိုး)
- [ ] **`C:` နေရာလပ် ~250 MB ပဲ ကျန် — Docker disk image `D:` ရွှေ့ခြင်း သို့ space ရှင်းခြင်း အရေးပေါ်**
- [x] Failed login audit log — Phase 13 တွင် ထည့်ပြီး
- [ ] နောင် phase တွေမှာ service level enforce လုပ်ရန်: order totals ကိုက်ညီမှု, debt.customer == order.customer, room charge ↔ session ကိုက်ညီမှု
- [ ] `backend/AGENTS.md` — pre-Boost setup text ဟောင်း ကျန်
- [x] Customer statement (`/reports/customer-statement`), supplier payment history (`/reports/supplier-payments`) — CSV export ပါ
