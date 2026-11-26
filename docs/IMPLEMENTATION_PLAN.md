# OrderFlow — Implementation Plan

## Milestones

The project is built in **8 milestones**, each delivering a working, testable vertical slice. No milestone should take more than a few focused sessions. Each milestone ends with running tests and manual verification.

All product decisions are finalized. No open questions remain before implementation can begin.

---

## Milestone 1: Project Scaffolding & Docker Environment

**Goal:** A running Laravel + Vue dev environment with Docker Compose, database connected, "hello world" API responding.

### Tasks
1. Initialize Git repository with `.gitignore`
2. Create Laravel 13 project in `backend/`
3. Create Vue 3 + TypeScript project in `frontend/` (Vite)
4. Install Tailwind CSS and configure base theme (charcoal + orange palette)
5. Set up Docker Compose: PHP-FPM, Nginx, MySQL 8 (dev), MySQL 8 (test), Node (Vite dev)
6. Configure Laravel `.env` for Docker MySQL connection
7. Configure `phpunit.xml` and `.env.testing` to use the `mysql-test` Docker service
8. Verify: `docker-compose up` → API returns JSON at `http://localhost/api/health`
9. Verify: Frontend loads at `http://localhost:5173` with Tailwind working
10. Set up `tailwind.config.ts` with RTL-aware utilities
11. Set up `vue-i18n` with `fa.json` placeholder; set `dir="rtl"` as default

### Deliverables
- Running Docker environment (including test MySQL)
- Laravel API responding
- Vue + Tailwind rendering in RTL mode
- Git repo initialized

---

## Milestone 2: Authentication

**Goal:** Users can register, log in, log out. API is protected by Sanctum tokens. Frontend has login/register pages and stores auth state.

### Tasks
1. Run `php artisan install:api` (Sanctum setup)
2. Create `shops` migration and `Shop` model
3. Create `order_number_sequences` migration and model (one row per shop, `last_number` default 0)
4. Modify `users` migration if needed (keep default Laravel fields)
5. Create `AuthController` with register, login, logout, user endpoints
6. Registration creates a user + shop + order_number_sequence row in a transaction
7. Create Form Requests: `RegisterRequest`, `LoginRequest`
8. Create API Resources: `UserResource`, `ShopResource`
9. Set up Sanctum auth middleware on API routes
10. Frontend: Create API client (Axios instance with token handling)
11. Frontend: Create Pinia auth store
12. Frontend: Build login and register pages (Persian labels, RTL)
13. Frontend: Set up Vue Router with auth guards
14. Frontend: Build minimal AppLayout (sidebar placeholder, header with logout)
15. Write feature tests (against MySQL): registration, login, logout, auth guard

### Deliverables
- Working register → login → access protected route → logout flow
- Tests passing against MySQL
- Frontend auth flow working end-to-end

---

## Milestone 3: Shop Setup & Tenant Isolation Foundation

**Goal:** Shop profile is viewable and editable. Tenant isolation pattern is established and tested.

### Tasks
1. Create `ShopController` (show, update)
2. Create `ShopPolicy` (only the shop owner can view/update)
3. Create Form Request: `UpdateShopRequest`
4. Frontend: Shop settings page (edit name, description) — Persian UI
5. Establish the `shopId()` helper pattern for controllers
6. Write tenant isolation tests: create two users/shops, verify data separation
7. Document the tenant scoping convention for future controllers

### Deliverables
- Shop profile CRUD
- Tenant isolation pattern established
- Isolation tests passing against MySQL

---

## Milestone 4: Customer Management

**Goal:** Full customer CRUD with soft deletes, search, pagination, and archive/restore. First real data module using the established patterns.

### Tasks
1. Create `customers` migration with indexes and `deleted_at` column
2. Create `Customer` model (with `SoftDeletes`, `$fillable`, relationship to `Shop`)
3. Create `CustomerController` (index, store, show, update, destroy, restore)
   - `index`: defaults to active customers; optional `?archived=1` filter
   - `show`, `restore`, `orders`: use explicit tenant-scoped `withTrashed()` resolution (`where('shop_id', $this->shopId())`), not implicit route model binding
   - `destroy`: soft-deletes (archives) the customer
   - `restore`: un-archives a soft-deleted customer
4. Create `CustomerPolicy` (all actions scoped to shop; handles archive/restore authorization)
5. Create Form Requests: `StoreCustomerRequest`, `UpdateCustomerRequest`
6. Create API Resource: `CustomerResource`, `CustomerCollection`
7. Implement search (name, phone) and pagination — search only active customers by default
8. Frontend: Customers list page with search, pagination, and archived filter toggle
9. Frontend: Create/edit customer form (modal or page)
10. Frontend: Customer detail page (show order history, archive/restore button)
11. Write feature tests:
    - CRUD, search, pagination, tenant isolation
    - Soft-delete and restore
    - Archived customer not visible in default list
    - Archived customer from shop A not accessible by shop B (even via `withTrashed`)
12. Create `CustomerFactory` for tests

### Deliverables
- Working customer management with archive/restore
- Search and pagination pattern reusable for other modules
- Soft-delete isolation tests passing

---

## Milestone 5: Product Management

**Goal:** Full product CRUD with soft deletes, search, and active/inactive filtering. All prices stored as integer Toman.

### Tasks
1. Create `products` migration with indexes, soft delete column, and `price` as `BIGINT` (integer Toman)
2. Create `Product` model (`SoftDeletes` trait, relationships)
3. Create `ProductController` (index, store, show, update, destroy, restore)
   - `restore`: use explicit tenant-scoped `withTrashed()` resolution (`where('shop_id', $this->shopId())`)
4. Create `ProductPolicy` (including `restore` authorization)
5. Create Form Requests: `StoreProductRequest`, `UpdateProductRequest`
   - Validate `price` is a positive integer
6. Create API Resource: `ProductResource`
7. Implement search, active/inactive filter, pagination
8. Frontend: Products list page with filters
9. Frontend: Create/edit product form — price input as integer Toman, display formatted with تومان
10. Write feature tests (including integer price storage verification, product soft-delete and restore, and cross-tenant `withTrashed()` isolation)
11. Create `ProductFactory`

### Deliverables
- Working product management with soft deletes
- Integer Toman prices verified end-to-end
- Filtering and search
- Tests passing

---

## Milestone 6: Order Creation & Order Items

**Goal:** Users can create orders with line items. Prices are snapshotted as immutable integer Toman values. Totals are calculated server-side. Order numbers are generated safely. This is the core business logic milestone.

### Tasks
1. Create `orders` migration (with `order_number`, `status`, totals as `BIGINT`, indexes)
   - Unique index on `(shop_id, order_number)`
2. Create `order_items` migration (all monetary fields as `BIGINT`)
3. Create `OrderStatus` PHP enum with allowed transitions
4. Create `Order` model, `OrderItem` model
5. Create `OrderController` (index, store, show)
6. Create `OrderPolicy`
7. Order creation logic (in a service class — this is complex enough to warrant one):
   - Validate customer belongs to shop **and is not archived** (`whereNull('deleted_at')`)
   - Validate products belong to the current shop, are active (`is_active = true`), and are **not soft-deleted** (`deleted_at IS NULL`)
   - Accept optional `unit_price` override per item (integer `1` to `10,000,000,000` Toman); default to product's current price
   - Snapshot product names and unit prices onto `order_items`
   - Calculate `line_total = unit_price * quantity` (integer arithmetic)
   - Calculate `subtotal = sum(line_totals)` (integer arithmetic, server-computed)
   - Validate `0 <= discount <= subtotal` against the **server-computed** `subtotal` (never trust any client-provided subtotal)
   - Calculate `total = subtotal - discount` (integer arithmetic)
   - Generate order number via `order_number_sequences` with `FOR UPDATE` lock
   - Wrap everything in a database transaction
8. **Inline customer creation**: if the request includes a `new_customer` object (name + phone) instead of `customer_id`, create the customer within the same transaction and use it for the order
9. Create Form Requests: `StoreOrderRequest`
   - Enforce mutual exclusivity between `customer_id` and `new_customer` using explicit Laravel rules (`required_without` and `prohibited_with`); require `new_customer.name` and `new_customer.phone` when inline customer creation is selected
   - Validate each item's `product_id`, `quantity` (integer, min `1`, max `10,000`), optional `unit_price` (integer, min `1`, max `10,000,000,000` Toman)
   - Validate `discount` is a non-negative integer, default `0` (upper bound `<= subtotal` enforced against server-computed `subtotal`)
10. Create API Resources: `OrderResource`, `OrderItemResource`
    - Order detail loads customer via `withTrashed()` so archived customers still display
11. Frontend: Order creation page
    - Customer selector: search active customers + inline quick-create form (name + phone)
    - Product line item rows: pick product, quantity, price auto-fills (editable)
    - Running total display (formatted integer Toman with تومان label)
    - Discount field (integer Toman)
    - Notes field
12. Frontend: Orders list page (with status filter, search by customer name or order number, pagination)
13. Frontend: Order detail page (shows customer even if archived, with visual indicator)
14. Write feature tests:
    - Order creation with correct integer snapshots
    - Total calculation accuracy (integer arithmetic, no rounding)
    - Unit price override works correctly
    - Inline customer creation during order
    - Validation: archived customer rejected, invalid product rejected, negative quantity rejected
    - Order number sequential and unique per shop
    - Order number generation under simulated concurrency (two orders for same shop in quick succession)
    - Tenant isolation for orders
    - Customer displayed correctly on order even after archiving
15. Create `OrderFactory`, `OrderItemFactory`

### Deliverables
- Working order creation flow end-to-end
- Price snapshotting verified (immutable integers)
- Concurrency-safe order number generation verified
- Inline customer creation verified
- Archived customer exclusion verified
- Tests passing

---

## Milestone 7: Order Status Lifecycle & Delivery Tracking

**Goal:** Orders can transition through statuses. Status history is recorded. Delivery info can be added.

### Tasks
1. Create `order_status_history` migration
2. Create `delivery_info` migration
3. Create `OrderStatusHistory` model, `DeliveryInfo` model
4. Add status transition endpoint to `OrderController`
5. Validate transitions against the `OrderStatus` enum's allowed map
6. Record status changes in `order_status_history`
7. Create `DeliveryInfoController` or add delivery endpoints to `OrderController`
8. Create Form Requests: `UpdateOrderStatusRequest`, `StoreDeliveryInfoRequest`
9. Create API Resources: `DeliveryInfoResource`, `OrderStatusHistoryResource`
10. Frontend: Status transition buttons on order detail page
11. Frontend: Delivery info form on order detail page
12. Frontend: Status history timeline on order detail page
13. Write feature tests:
    - Valid transitions succeed
    - Invalid transitions are rejected
    - Status history is recorded
    - Delivery info CRUD
    - Delivery info locked after delivered/cancelled
14. Update order detail page to show all related data

### Deliverables
- Complete order lifecycle
- Delivery tracking
- Status history audit trail
- Tests passing

---

## Milestone 8: Dashboard & Reports

**Goal:** Dashboard shows key metrics. Reports provide sales insights. The MVP is feature-complete.

### Tasks
1. Create `DashboardController` with aggregated queries
   - Today's order count and revenue (integer Toman)
   - Orders by status (counts)
   - Recent orders (last 10)
   - Top 5 products (last 30 days)
2. Create `ReportController`
   - Sales summary (total revenue, order count, avg order value for date range) — all integer Toman
   - Revenue by day (for charting)
   - Top products by quantity and revenue
3. Optimize queries (single queries with aggregates, avoid N+1)
4. Ensure report queries include `shop_id` scope and handle archived customers correctly (orders from archived customers are included in reports)
5. Frontend: Dashboard page with stats cards, charts, recent orders — all values formatted as Persian Toman
6. Frontend: Reports page with date range picker and charts
7. Frontend: Use a lightweight chart library (Chart.js or similar)
8. Write feature tests for report accuracy (verify integer arithmetic in aggregations)
9. Final polish: empty states, loading states, error states across all pages

### Deliverables
- Working dashboard
- Working reports
- MVP feature-complete
- All tests passing

---

## Post-MVP (not scheduled, listed for context)

These are not part of the implementation plan but are likely next:

- Performance optimization and query profiling
- Proper error monitoring (Sentry or similar)
- Production Docker configuration
- CI/CD pipeline
- Multi-user / team roles and permissions
- Product images
- CSV export
- Email notifications
- English UI translation
- Production deployment

---

## Security & Tenant-Isolation Risks

| # | Risk | Severity | Mitigation |
|---|---|---|---|
| 1 | Query missing `shop_id` scope → cross-tenant data leak | **Critical** | Explicit scoping in every query + isolation tests for every resource |
| 2 | Client sends `shop_id` in request body → tenant spoofing | **Critical** | Never read `shop_id` from request; always from `auth()->user()->shop` |
| 3 | `withTrashed()` query omits `shop_id` → leaks archived records across tenants | **Critical** | Every `withTrashed()` call chains `where('shop_id', ...)`. Dedicated tests verify this. |
| 4 | Route model binding resolves another shop's record | **High** | Authorization policies on every controller action |
| 5 | Client manipulates order totals or line prices | **High** | Server calculates all monetary values as integers; client values are ignored for `line_total`, `subtotal`, `total` |
| 6 | Mass assignment of protected fields (`status`, `shop_id`, `order_number`, totals) | **High** | Explicit `$fillable` on every model; these fields are never fillable |
| 7 | Archived customer used in new order (bypassing soft-delete check) | **High** | Order creation validates `customer_id` is active (`whereNull('deleted_at')`) and belongs to shop |
| 8 | Concurrent order creation produces duplicate order numbers | **High** | `FOR UPDATE` row lock on `order_number_sequences` + unique index on `orders(shop_id, order_number)` |
| 9 | IDOR on delete/restore (archiving/restoring another shop's customer by guessing ID) | **High** | Policy checks ownership before every action including restore |
| 10 | Brute-force login attempts | **Medium** | Laravel's rate limiting on auth routes |
| 11 | Invalid status transitions (e.g., `delivered` → `pending`) | **Medium** | Enum-based transition map, validated server-side |
| 12 | Floating-point rounding in monetary calculations | **Medium** | All monetary values are `BIGINT` (integer Toman). No `decimal`, no `float` anywhere. |
| 13 | N+1 queries in list endpoints degrade performance | **Medium** | Eager loading with `with()` on all relationship-heavy queries |
| 14 | Frontend exposes sensitive data in JS bundle | **Low** | No secrets in frontend code; API tokens in memory/localStorage only |
| 15 | SQL injection via raw queries | **Low** | Use Eloquent/Query Builder exclusively; no raw SQL without bindings |
| 16 | Stale product prices in concurrent order creation | **Low** | Price is snapshotted at creation time within a transaction; acceptable for MVP |
