# OrderFlow — Architecture

## Overview

OrderFlow is a **modular monolith**: a single Laravel application with a Vue 3 SPA frontend, organized into logical modules but deployed as one unit. The backend exposes a REST API consumed by the frontend via Sanctum-authenticated requests.

```
┌──────────────────────────────────────────────┐
│                  Browser                     │
│         Vue 3 + TypeScript SPA               │
│         (Tailwind CSS, RTL, Persian-first)   │
└──────────────┬───────────────────────────────┘
               │ HTTP (JSON API)
               │ Authorization: Bearer <token>
┌──────────────▼───────────────────────────────┐
│              Laravel 13 API                  │
│  ┌─────────┬──────────┬──────────┬────────┐  │
│  │  Auth   │ Customers│ Products │ Orders │  │
│  │ Module  │  Module  │  Module  │ Module │  │
│  └─────────┴──────────┴──────────┴────────┘  │
│  ┌─────────┬──────────┬──────────┐           │
│  │  Shop   │ Reports  │ Delivery │           │
│  │ Module  │  Module  │  Module  │           │
│  └─────────┴──────────┴──────────┘           │
│          Sanctum · Policies · Scopes         │
└──────────────┬───────────────────────────────┘
               │
┌──────────────▼───────────────────────────────┐
│              MySQL 8                         │
└──────────────────────────────────────────────┘
```

---

## Repository Structure

```
orderflow/
├── docs/                        # Project documentation
│   ├── PRODUCT.md
│   ├── ARCHITECTURE.md
│   └── IMPLEMENTATION_PLAN.md
│
├── backend/                     # Laravel 13 application
│   ├── app/
│   │   ├── Enums/               # PHP enums (OrderStatus, etc.)
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   │   ├── Auth/        # AuthController (login, register, logout)
│   │   │   │   ├── CustomerController.php
│   │   │   │   ├── ProductController.php
│   │   │   │   ├── OrderController.php
│   │   │   │   ├── DashboardController.php
│   │   │   │   ├── ReportController.php
│   │   │   │   └── ShopController.php
│   │   │   ├── Requests/        # Form Request classes for validation
│   │   │   ├── Resources/       # API Resource classes for response shaping
│   │   │   └── Middleware/       # Custom middleware (if needed beyond defaults)
│   │   ├── Models/
│   │   │   ├── User.php
│   │   │   ├── Shop.php
│   │   │   ├── Customer.php     # Uses SoftDeletes
│   │   │   ├── Product.php      # Uses SoftDeletes
│   │   │   ├── Order.php
│   │   │   ├── OrderItem.php
│   │   │   ├── OrderStatusHistory.php
│   │   │   └── DeliveryInfo.php
│   │   ├── Policies/            # Authorization policies
│   │   └── Services/            # Business logic (only when controllers get too heavy)
│   │
│   ├── database/
│   │   ├── migrations/
│   │   ├── factories/
│   │   └── seeders/
│   │
│   ├── routes/
│   │   └── api.php              # All API routes
│   │
│   ├── tests/
│   │   ├── Feature/             # API / integration tests (run against MySQL)
│   │   └── Unit/                # Unit tests for business logic
│   │
│   ├── config/
│   ├── storage/
│   ├── composer.json
│   ├── phpunit.xml
│   └── .env.example
│
├── frontend/                    # Vue 3 + TypeScript SPA
│   ├── src/
│   │   ├── assets/              # Static assets, fonts
│   │   ├── components/          # Shared UI components
│   │   │   ├── ui/              # Base components (Button, Input, Modal, Table, etc.)
│   │   │   └── layout/          # AppLayout, Sidebar, Header, etc.
│   │   ├── composables/         # Vue composables (useAuth, usePagination, etc.)
│   │   ├── pages/               # Page-level components (one per route)
│   │   │   ├── auth/
│   │   │   ├── dashboard/
│   │   │   ├── customers/
│   │   │   ├── products/
│   │   │   ├── orders/
│   │   │   └── reports/
│   │   ├── router/              # Vue Router config
│   │   ├── stores/              # Pinia stores (auth, shop)
│   │   ├── services/            # API client (axios instance + typed API calls)
│   │   ├── types/               # TypeScript interfaces/types
│   │   ├── i18n/                # Localization (fa.json only for MVP)
│   │   ├── App.vue
│   │   └── main.ts
│   │
│   ├── public/
│   ├── index.html
│   ├── package.json
│   ├── tsconfig.json
│   ├── vite.config.ts
│   ├── tailwind.config.ts
│   └── postcss.config.js
│
├── docker/                      # Docker configuration
│   ├── nginx/
│   │   └── default.conf
│   ├── php/
│   │   └── Dockerfile
│   └── node/
│       └── Dockerfile
│
├── docker-compose.yml           # Includes mysql-test service for tests
├── .gitignore
├── .editorconfig
└── README.md
```

### Why this structure?

- **`backend/` and `frontend/` at the root** — clear separation; each has its own dependency management. No confusion about which `package.json` or `composer.json` is which.
- **Flat controller directory** — with ~6 controllers, namespaced subdirectories add noise, not clarity. Auth gets its own subfolder because login/register/logout are conceptually separate from resource CRUD.
- **`Services/` only when needed** — if a controller action is 15 lines of straightforward Eloquent, it stays in the controller. A service class is introduced only when logic is reused or a controller action becomes genuinely complex (e.g., order creation with price snapshotting, total calculation, status initialization, and delivery info — all in a transaction).
- **No repository pattern** — Eloquent is the data layer. Adding repositories over Eloquent for a monolith of this size adds indirection with no benefit.
- **Policies over gates** — each model that belongs to a shop gets a Policy class. This keeps authorization declarative and testable.

---

## Database Schema

### Entity-Relationship Diagram

```mermaid
erDiagram
    users ||--|| shops : "owns"
    shops ||--|| order_number_sequences : "has"
    shops ||--o{ customers : "has"
    shops ||--o{ products : "has"
    shops ||--o{ orders : "has"
    customers ||--o{ orders : "places"
    orders ||--o{ order_items : "contains"
    orders ||--o| delivery_info : "has"
    orders ||--o{ order_status_history : "tracks"
    products ||--o{ order_items : "referenced by"

    users {
        bigint id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
        timestamps created_at
        timestamps updated_at
    }

    shops {
        bigint id PK
        bigint user_id FK_UK
        string name
        string description
        timestamps created_at
        timestamps updated_at
    }

    order_number_sequences {
        bigint id PK
        bigint shop_id FK_UK
        bigint last_number
    }

    customers {
        bigint id PK
        bigint shop_id FK
        string name
        string phone
        string email
        text address
        text notes
        timestamp deleted_at
        timestamps created_at
        timestamps updated_at
    }

    products {
        bigint id PK
        bigint shop_id FK
        string name
        string sku
        bigint price
        text description
        boolean is_active
        timestamp deleted_at
        timestamps created_at
        timestamps updated_at
    }

    orders {
        bigint id PK
        bigint shop_id FK
        bigint customer_id FK
        string order_number
        enum status
        bigint subtotal
        bigint discount
        bigint total
        text notes
        timestamps created_at
        timestamps updated_at
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        string product_name
        bigint unit_price
        int quantity
        bigint line_total
        timestamp created_at
    }

    delivery_info {
        bigint id PK
        bigint order_id FK_UK
        string recipient_name
        text address
        string postal_code
        string tracking_code
        text notes
        timestamps created_at
        timestamps updated_at
    }

    order_status_history {
        bigint id PK
        bigint order_id FK
        enum old_status
        enum new_status
        timestamps created_at
    }
```

### Key Schema Decisions

| Decision | Rationale |
|---|---|
| `shops.user_id` is unique | One user = one shop for MVP. Easy to relax later. |
| `products` use soft deletes | Products referenced by past orders must remain queryable. |
| `customers` use soft deletes | Customers with order history must never be physically deleted. Archived customers remain accessible in historical orders but **cannot be selected for new orders**. They can be restored (un-archived). |
| `order_items.product_name` and `unit_price` are **immutable snapshots** | Orders must remain correct even if the product is edited or deleted. The server snapshots these values at order creation time. |
| `order_items.product_id` is a nullable FK | If the product is soft-deleted, the FK still resolves. Product ID is kept for analytics. |
| `orders.order_number` is `ORD-000001`, scoped per shop | Human-readable, sequential, generated via `order_number_sequences` table with row-level locking (`FOR UPDATE`) for concurrency safety. Never uses `COUNT(*)+1`. Uniqueness enforced by a composite unique index on `(shop_id, order_number)`. |
| `order_number_sequences` is a dedicated table | Provides a concurrency-safe, database-backed counter per shop. See "Order Number Generation Strategy" below. |
| `delivery_info` is a separate table | Not every order needs delivery info (pickup, etc.). Keeps the orders table lean. |
| `order_status_history` records transitions | Provides an audit trail for when each status change happened. |
| **All monetary fields use `BIGINT`** (integer Toman) | No decimals, no floating-point rounding. `1000` means 1,000 Toman. This applies to `products.price`, `order_items.unit_price`, `order_items.line_total`, `orders.subtotal`, `orders.discount`, and `orders.total`. |
| All tenant-owned tables have `shop_id` | The universal scoping column for tenant isolation. |
| `orders.customer_id` is non-nullable | Customers are soft-deleted, never physically removed, so the FK always resolves. Every order must have a customer. |
| `order_items` has `created_at` only, no `updated_at` | Order items are immutable snapshots created once and never modified. Omitting `updated_at` makes this invariant explicit in the schema. |
| Only active, non-deleted products can be added to orders | A product must have `is_active = true` AND `deleted_at IS NULL` to be selectable during order creation. Inactive or soft-deleted products are excluded from the product selector. |
| `order_status_history` records transitions only | No entry is created when an order is first created with status `pending`. The first entry appears on the first transition (e.g., `pending` → `confirmed`). Both `old_status` and `new_status` are non-nullable. |
| `discount` must not exceed `subtotal` | The server enforces `0 ≤ discount ≤ subtotal` after computing the subtotal. A discount larger than the subtotal is rejected. |
| `unit_price` max: 10,000,000,000; `quantity` max: 10,000 | Server-side upper bounds prevent integer overflow in `line_total` computation and catch input errors. Max `line_total` = 10¹⁰ × 10⁴ = 10¹⁴, well within `BIGINT` range. |

### Indexes

| Table | Index | Purpose |
|---|---|---|
| `customers` | `(shop_id, deleted_at, name)` | Customer search within a shop (excluding archived) |
| `customers` | `(shop_id, deleted_at, phone)` | Customer lookup by phone within a shop (excluding archived) |
| `products` | `(shop_id, deleted_at, is_active)` | Filtered product listings |
| `products` | `(shop_id, deleted_at, name)` | Product search within a shop |
| `orders` | `(shop_id, status)` | Filtered order listings |
| `orders` | `(shop_id, created_at)` | Date-sorted order listings and reports |
| `orders` | `(shop_id, customer_id)` | Customer order history |
| `orders` | `(shop_id, order_number)` unique | Order number uniqueness per shop |
| `order_items` | `(order_id)` | Line items for an order (FK index) |
| `order_status_history` | `(order_id, created_at)` | Status timeline for an order |
| `order_number_sequences` | `(shop_id)` unique | One sequence row per shop |

---

## Order Number Generation Strategy

Order numbers follow the format `ORD-000001`, are scoped per shop, and must be safe under concurrent requests.

### Approach: Dedicated Sequence Table with Row-Level Locking

```
order_number_sequences
├── id (PK)
├── shop_id (FK, unique)
└── last_number (BIGINT, default 0)
```

**How it works:**

1. A row is created in `order_number_sequences` for each shop when the shop is created, with `last_number = 0`.
2. When creating an order, inside a **single database transaction** that also creates the order and its items:
   a. `SELECT last_number FROM order_number_sequences WHERE shop_id = ? FOR UPDATE` — acquires an exclusive row-level lock. Any concurrent order creation for the **same shop** blocks here until this transaction commits or rolls back.
   b. Read the value returned by the SELECT into PHP (e.g., `$currentNumber = 0`).
   c. Compute the next number: `$nextNumber = $currentNumber + 1`.
   d. `UPDATE order_number_sequences SET last_number = ? WHERE shop_id = ?` — write `$nextNumber` back.
   e. Format: `sprintf('ORD-%06d', $nextNumber)` → `ORD-000001`.
3. The order and its items are inserted within the **same transaction**.
4. The transaction commits, releasing the row lock. The next queued concurrent request (if any) can now acquire the lock and proceed.
5. A unique index on `orders(shop_id, order_number)` provides a database-level safety net against duplicates.

**Rollback behavior:** Gaps in order numbers after rolled-back transactions (or failed order creation attempts) are acceptable and expected. Sequential continuity without gaps is not guaranteed, and gaps do not indicate data loss.

**Why this approach:**

| Alternative | Problem |
|---|---|
| `COUNT(*) + 1` | Race condition under concurrent requests; deleted orders break the count |
| `MAX(order_number) + 1` | Race condition; requires parsing strings; gaps from rollbacks |
| Application-level mutex (Redis, file lock) | External dependency; not atomic with the DB transaction |
| MySQL `AUTO_INCREMENT` | Global, not scoped per shop; gaps after rollbacks |
| UUID / ULID | Not human-readable; defeats the purpose |

The `FOR UPDATE` lock serializes only order creation within the same shop. Different shops lock different rows and do not block each other.

---

## Monetary Value Convention

**All monetary values throughout the entire stack are integer Toman.**

| Layer | Type | Example |
|---|---|---|
| MySQL columns | `BIGINT` | `150000` (= 150,000 Toman) |
| PHP / Laravel | `int` | `150000` |
| API JSON responses | `number` (integer) | `{"total": 150000}` |
| TypeScript / Vue | `number` | `150000` |
| Display (frontend) | Formatted string | `۱۵۰,۰۰۰ تومان` |

**Rules:**
- No `decimal`, no `float`, no `double` anywhere in the stack.
- The frontend is responsible for formatting integers into human-readable Persian strings with thousands separators and the تومان label.
- The server performs all arithmetic (`line_total = unit_price * quantity`, `subtotal = sum(line_totals)`, `total = subtotal - discount`). Any client-computed `line_total`, `subtotal`, or `total` values are ignored.
- Server-side upper bounds apply to order items: `unit_price` max `10,000,000,000` Toman, `quantity` max `10,000` per order item.
- `discount` must satisfy `0 <= discount <= subtotal`, validated against the **server-computed** `subtotal` (never a client-supplied subtotal).
- Product prices in the database are stored as integer Toman. The price field in the product form accepts a plain number input (the user types `150000`, not `150,000`; the frontend may add visual formatting but transmits the raw integer).

---

## Historical Order Snapshots

Orders are immutable records. Once created, no external change can alter what an order says.

### What is snapshotted at order creation time

| Field | Source | Stored on |
|---|---|---|
| `product_name` | `products.name` at creation time | `order_items` |
| `unit_price` | Product's current price (or shop owner's override) | `order_items` |
| `quantity` | From the request | `order_items` |
| `line_total` | Server-calculated: `unit_price * quantity` | `order_items` |
| `product_id` | The product's ID (nullable FK, for analytics) | `order_items` |
| `subtotal` | Server-calculated: `sum(line_totals)` | `orders` |
| `discount` | From the request (integer Toman) | `orders` |
| `total` | Server-calculated: `subtotal - discount` | `orders` |
| `customer_id` | The customer's ID (FK) | `orders` |

### What happens when source data changes after order creation

| Change | Effect on existing orders |
|---|---|
| Product name edited | No effect — `order_items.product_name` is a snapshot |
| Product price changed | No effect — `order_items.unit_price` is a snapshot |
| Product soft-deleted | No effect — `order_items.product_name` is readable; `product_id` FK still resolves to the soft-deleted record |
| Customer archived (soft-deleted) | No effect — `orders.customer_id` FK still resolves; customer name is readable via the relationship (soft-deleted records are included when loading order relationships) |
| Customer restored | No effect on past orders; customer becomes selectable for new orders |

---

## Archived Customer Behavior

Customers use Laravel's `SoftDeletes` trait. A soft-deleted customer is considered "archived."

### Rules

1. **Archived customers are excluded from the customer selector** when creating new orders. The order creation endpoint validates that the selected `customer_id` refers to a non-archived customer (`whereNull('deleted_at')`).
2. **Archived customers remain visible** in:
   - Historical order detail views (the order's customer relationship loads with `withTrashed()`)
   - Customer order history (if accessed directly by ID with `withTrashed()`)
   - Reports and dashboard data (aggregations include orders from archived customers)
3. **Archived customers can be restored** (un-archived) via a dedicated restore endpoint.
4. **The customer list page** defaults to showing active customers, with an optional filter to show archived customers.
5. **Customer search during order creation** only searches active customers.

### Authorization & Resolution Implications

- Soft-deleted customer resolution for `show`, `restore`, and `orders` endpoints must be **explicit and tenant-scoped** using `Customer::withTrashed()->where('shop_id', $this->shopId())->findOrFail($id)` (do not rely on ambiguous implicit route model binding for soft-deleted records).
- The `CustomerPolicy` must handle both active and archived states:
  - `view`: Allowed for both active and archived customers belonging to the shop
  - `update`: Allowed only for active customers (or as part of a restore action)
  - `delete` (archive): Allowed for active customers
  - `restore`: Allowed for archived customers
- The `OrderPolicy` and order creation validation must verify `customer_id` points to an active, non-archived customer belonging to the shop.

---

## API Endpoints

All endpoints are prefixed with `/api`. Authenticated endpoints require `Authorization: Bearer <token>`.

### Authentication

| Method | Endpoint | Description | Auth |
|---|---|---|---|
| POST | `/auth/register` | Register a new user + shop | No |
| POST | `/auth/login` | Login, receive token | No |
| POST | `/auth/logout` | Revoke current token | Yes |
| GET | `/auth/user` | Get current user + shop | Yes |

### Shop

| Method | Endpoint | Description |
|---|---|---|
| GET | `/shop` | Get current user's shop |
| PUT | `/shop` | Update shop name/description |

### Customers

| Method | Endpoint | Description |
|---|---|---|
| GET | `/customers` | List active customers (paginated, searchable). Optional `?archived=1` filter to include archived. |
| POST | `/customers` | Create a customer |
| GET | `/customers/{customer}` | View a customer (active or archived) |
| PUT | `/customers/{customer}` | Update a customer (active only) |
| DELETE | `/customers/{customer}` | Soft-delete (archive) a customer |
| POST | `/customers/{customer}/restore` | Restore an archived customer |
| GET | `/customers/{customer}/orders` | List orders for a customer (active or archived) |

### Products

| Method | Endpoint | Description |
|---|---|---|
| GET | `/products` | List products (paginated, searchable, filterable) |
| POST | `/products` | Create a product |
| GET | `/products/{product}` | View a product |
| PUT | `/products/{product}` | Update a product |
| DELETE | `/products/{product}` | Soft-delete a product |
| POST | `/products/{product}/restore` | Restore a soft-deleted product (explicit tenant-scoped `withTrashed()` resolution, authorized via `ProductPolicy`) |

### Orders

| Method | Endpoint | Description |
|---|---|---|
| GET | `/orders` | List orders (paginated, filterable by status, searchable) |
| POST | `/orders` | Create an order (with items, optional delivery info). Validates customer is active. |
| GET | `/orders/{order}` | View an order with items, delivery info, and customer (including archived customers via `withTrashed`) |
| PATCH | `/orders/{order}/status` | Transition order status |
| PUT | `/orders/{order}/delivery` | Add or update delivery info |

### Dashboard

| Method | Endpoint | Description |
|---|---|---|
| GET | `/dashboard` | Aggregated dashboard data |

### Reports

| Method | Endpoint | Description |
|---|---|---|
| GET | `/reports/sales` | Sales summary for a date range |
| GET | `/reports/revenue-chart` | Daily revenue data for charting |
| GET | `/reports/top-products` | Top products by quantity or revenue |

---

## Tenant Isolation Strategy

This is the most critical security concern in the application.

### Rules

1. **Every tenant-scoped query must include `where('shop_id', $shopId)`** — no exceptions.
2. **The `shop_id` is never accepted from the client** — it is always resolved from the authenticated user's shop on the server.
3. **Route model binding must be scoped to the shop** — a customer/product/order ID from one shop must never resolve in another shop's context.
4. **Policies enforce ownership** — even if a query somehow returns a cross-tenant record, the policy must reject it.
5. **No global scopes** — global scopes are fragile (they can be accidentally removed with `withoutGlobalScopes()`). Instead, we use explicit query scoping and policies.
6. **Soft-deleted records remain tenant-scoped** — `withTrashed()` queries must still include `where('shop_id', $shopId)`. A soft-deleted customer or product from shop A must never be visible to shop B.

### Implementation Approach

```php
// In a base controller or trait:
protected function shopId(): int
{
    return auth()->user()->shop->id;
}

// Order creation — validate customer is active AND belongs to shop:
Customer::where('shop_id', $this->shopId())
    ->whereNull('deleted_at')
    ->findOrFail($request->customer_id);

// Explicit tenant-scoped resolution for endpoints that include soft-deleted records
// (e.g., customer show, restore, orders; product restore):
public function show(int $id)
{
    $customer = Customer::withTrashed()
        ->where('shop_id', $this->shopId())
        ->findOrFail($id);

    $this->authorize('view', $customer);
    return new CustomerResource($customer);
}
```

### Risks and Mitigations

| Risk | Mitigation |
|---|---|
| Developer forgets `shop_id` scope in a query | Code review + feature tests that create two shops and verify isolation |
| Mass assignment of `shop_id` from request | `shop_id` is never in `$fillable`; it is set explicitly in the controller |
| Route model binding resolves another shop's record | Authorization policy rejects it; additionally, scoped route binding can be used |
| Report queries aggregate across shops | Report queries always include `shop_id` in WHERE clause |
| Future developer adds a global scope and later bypasses it | We don't use global scopes; explicit scoping is deliberate |
| `withTrashed()` query omits `shop_id` scope → leaks archived records across tenants | Every `withTrashed()` call must still chain `where('shop_id', ...)`. Feature tests verify this. |
| Archived customer from shop A used in shop B's order | Order creation validates `customer_id` belongs to the authenticated shop AND is not soft-deleted |
| Concurrent order number generation produces duplicates | `FOR UPDATE` row lock on `order_number_sequences` + unique index on `orders(shop_id, order_number)` |

---

## Security Considerations

### Input Validation
- **All requests** go through Form Request classes — no inline validation in controllers
- Request classes define `rules()` and `authorize()` (authorization can delegate to policies)
- Monetary values from the client are **never trusted for totals** — the server calculates `line_total`, `subtotal`, and `total`
- The client may send a `unit_price` override per line item, but the server validates it is a positive integer within bounds (`1` to `10,000,000,000` Toman)
- Order item `quantity` is validated as a positive integer (`1` to `10,000` per item)
- `discount` is validated as `0 <= discount <= subtotal` against the **server-computed** `subtotal` (never a client-supplied subtotal)

### Mass Assignment
- Every model defines explicit `$fillable` arrays
- `shop_id`, `id`, `order_number`, computed totals (`line_total`, `subtotal`, `total`), and `status` are **never fillable**
- Sensitive fields are set explicitly in controller logic

### Authentication
- Laravel Sanctum with token-based auth
- Tokens are hashed (SHA-256) in the database
- Logout revokes the current token
- No session-based auth for the API

### Authorization
- Policy classes for Customer, Product, Order, DeliveryInfo
- Every controller action calls `$this->authorize()` or uses `can` middleware
- Policies verify `$model->shop_id === $user->shop->id`
- Customer policies handle soft-delete states: archive, restore, view-when-archived

### Duplicate/Manipulation Protection
- Order creation should be idempotent-safe (consider a client-generated idempotency key or debounce)
- Prices are snapshotted server-side from the product at creation time (client can send a unit price override but cannot manipulate totals)
- Status transitions are validated against allowed transitions
- Order number generation uses database-level locking; unique index prevents duplicates even if the lock is somehow bypassed

### SQL Injection & XSS
- Eloquent parameterized queries prevent SQL injection
- Vue 3's template rendering escapes output by default (no `v-html` with user data)
- API responses are JSON (not HTML), minimizing XSS surface

### Rate Limiting
- Laravel's built-in rate limiting on auth endpoints
- Consider rate limiting on order creation to prevent abuse

---

## Frontend Architecture

### State Management
- **Pinia** for global state (auth user, shop info)
- Component-local state for forms, filters, pagination
- No over-centralization of state — most data is fetched per-page

### API Client
- Single Axios instance with:
  - Base URL configuration
  - Auth token interceptor (reads token from Pinia/localStorage)
  - 401 interceptor (redirects to login)
  - Response error normalization

### Routing
- Vue Router with route guards:
  - `auth` guard: redirect to login if no token
  - `guest` guard: redirect to dashboard if already logged in

### Component Strategy
- **Base UI components** (`BaseButton`, `BaseInput`, `BaseModal`, `BaseTable`, `BasePagination`, `BaseSelect`) — built early, reused everywhere
- **Layout components** — `AppLayout` with sidebar navigation
- **Page components** — one per route, self-contained
- **No premature abstraction** — if a component is used in only one place, it stays in the page directory

### RTL / i18n
- Tailwind CSS RTL plugin or logical properties (`ps-`, `pe-`, `ms-`, `me-` instead of `pl-`, `pr-`, `ml-`, `mr-`)
- `vue-i18n` for string localization — **Persian (`fa.json`) only for MVP**
- `dir="rtl"` set on the root element (default; no toggle for MVP)
- Persian digits and date formatting via locale-aware formatters
- Monetary display: format integer Toman with Persian thousands separators and تومان label

### Styling
- Tailwind CSS with a custom theme:
  - Dark charcoal/neutral foundation
  - Orange accent colors
  - Consistent spacing and typography scale
- No CSS-in-JS, no Sass — Tailwind utilities + `@apply` where repetition is excessive

---

## Docker Compose Architecture

```yaml
services:
  app:         # PHP-FPM (Laravel)
  nginx:       # Web server, proxies to PHP-FPM
  mysql:       # MySQL 8 database (development)
  mysql-test:  # MySQL 8 database (testing, separate instance)
  node:        # Vite dev server for frontend HMR
```

- `app` runs PHP-FPM with Laravel
- `nginx` serves the API (proxied to `app`) and static frontend assets (in production) or proxies to Vite dev server (in development)
- `mysql` persists data in a named Docker volume (development database)
- `mysql-test` is a separate MySQL instance for running tests — isolated from development data, can be recreated freely
- `node` runs `npm run dev` for frontend hot reloading

---

## Testing Strategy

### What to Test

| Category | What | How |
|---|---|---|
| Tenant isolation | Two shops cannot see each other's data (including soft-deleted records) | Feature tests with two users/shops |
| Order creation | Prices are snapshotted, totals are calculated correctly as integers, items are saved | Feature test |
| Order number generation | Sequential numbers, no duplicates under concurrent requests | Feature test + unique constraint |
| Status transitions | Valid transitions succeed, invalid ones are rejected | Feature + unit test |
| Authorization | Users can only access their own shop's resources | Feature tests |
| Customer soft-delete | Archived customers cannot be used in new orders; remain visible in old orders | Feature tests |
| Validation | Invalid input is rejected with proper errors | Feature tests |
| Authentication | Register, login, logout, token handling | Feature tests |
| Monetary arithmetic | Integer Toman calculations are exact (no rounding) | Unit + feature tests |

### What NOT to Test (MVP)

- Simple Eloquent CRUD (covered by feature tests implicitly)
- Framework behavior (Sanctum itself, Eloquent internals)
- Frontend unit tests (manual testing is sufficient for MVP; add later)

### Test Tooling
- PHPUnit (ships with Laravel)
- **MySQL in Docker** (`mysql-test` service) — all tests run against MySQL, not SQLite
- Laravel's `RefreshDatabase` trait
- Factory classes for all models
- `phpunit.xml` and `.env.testing` configured to use the `mysql-test` database connection
