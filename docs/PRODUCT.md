# OrderFlow — Product Definition

## What is OrderFlow?

OrderFlow is an order management system designed for small businesses that sell through Instagram, WhatsApp, and similar social/messaging channels. These businesses take orders manually — via DMs, voice messages, or chat — and need a central place to manage their customers, catalog, orders, fulfillment, and deliveries.

OrderFlow replaces spreadsheets, paper notebooks, and scattered chat histories with a single dashboard that the shop owner (and optionally their staff) can use to run day-to-day operations.

---

## Target Users

| Who | How they work today |
|---|---|
| Solo Instagram shop owners | Copy-paste orders from DMs into notes or Excel |
| Small WhatsApp-based businesses | Track orders in group chats or personal memory |
| Home-based food / craft sellers | Write orders on paper, lose track of deliveries |
| Small teams (1–5 people) | Owner does everything; maybe one assistant helps pack/ship |

**Common pain points:**
- Losing track of who ordered what
- Miscalculating totals
- Forgetting to follow up on unpaid or undelivered orders
- No visibility into what sold well or how much revenue came in
- No way to look up a customer's order history

---

## MVP Scope (v1.0)

### 1. Authentication
- Register with email and password
- Login / logout
- Token-based API authentication (Laravel Sanctum)
- One user = one shop (single-tenant per user for MVP)

### 2. Shop / Tenant Setup
- Each user creates one shop on registration
- All data (customers, products, orders) belongs to a shop
- Strict server-side tenant isolation — no cross-shop data leaks
- Shop profile: name, optional description

### 3. Dashboard
- Today's order count and revenue
- Orders by status breakdown
- Recent orders list
- Top-selling products (last 30 days)
- Basic revenue chart (last 7 or 30 days)

### 4. Customer Management
- Create, view, edit, **soft-delete** (archive) customers
- Fields: name, phone, email (optional), address (optional), notes
- Search customers by name or phone
- View a customer's order history from their profile
- **Archived customers** remain visible in historical orders and reports
- **Archived customers cannot be selected for new orders** — the customer selector only shows active (non-archived) customers
- An archived customer can be **restored** (un-archived) if the shop owner wants to use them again

### 5. Product Management
- Create, view, edit, soft-delete (archive) products
- Soft-deleted (archived) products can be **restored**
- Fields: name, price (integer Toman), SKU (optional), description (optional), active/inactive toggle
- Search and filter products
- Product prices are reference prices; actual order prices are snapshotted at order creation time

### 6. Order Creation (Manual)
- Select an **active** customer or **create a new customer inline** (name + phone minimum)
- A separate full customer management page also exists for detailed customer creation/editing
- Add line items: pick product, set quantity, confirm/override unit price
- Unit price defaults to the product's current price but **can be overridden per line item** by the shop owner
- Auto-calculate line totals and order total — **all monetary arithmetic uses integer Toman (no decimals, no floating point)**
- Add optional order-level notes
- Add optional discount (flat amount in integer Toman for MVP)

### 7. Order Items & Pricing
- Each order item stores **immutable snapshots**: product reference, product name, unit price, quantity, line total
- Order stores: subtotal, discount, total — all as integer Toman
- **Prices are immutable after order creation** — editing a product later never alters historical orders
- Product name is snapshotted so orders remain readable even if the product is deleted
- The server calculates all totals; the client cannot manipulate `line_total`, `subtotal`, or `total`

### 8. Order Lifecycle
- Statuses: `pending` → `confirmed` → `processing` → `shipped` → `delivered` → `cancelled`
- Status transitions are validated (not any status to any status)
- `cancelled` is reachable from `pending`, `confirmed`, or `processing`
- Status change history is recorded with timestamps
- Orders can be viewed, filtered by status, searched by customer name or order number

### 9. Search, Filters & Pagination
- All list views (customers, products, orders) support:
  - Server-side pagination
  - Text search
  - Status filters (orders)
  - Sort by date, name, or total

### 10. Delivery Tracking
- Optional delivery information on an order: recipient name, address, postal code, delivery notes
- Optional tracking code (carrier-agnostic, just a text field)
- Delivery info is editable until order is delivered or cancelled

### 11. Basic Reporting
- Sales summary: total revenue, order count, average order value over a date range
- Revenue by day (chart data)
- Top products by quantity sold and by revenue
- Filter reports by date range
- All monetary values in reports are integer Toman

---

## Finalized Product Decisions

| # | Decision | Resolution |
|---|---|---|
| 1 | Customer deletion | **Soft delete (archive).** Customers with orders are never physically deleted. Archived customers remain in historical orders but cannot be selected for new orders. They can be restored. |
| 2 | Order number format | **`ORD-000001`** — human-readable sequential, scoped per shop. Concurrency-safe generation via database sequence (not `COUNT(*)+1`). Unique constraint enforced. |
| 3 | Order pricing | **Price override allowed.** Shop owner can change unit price per line item. Immutable snapshots stored. All monetary values are **integer Toman** (not `decimal`, not float). |
| 4 | Currency | **Toman only** for MVP. No multi-currency. Display label: تومان. |
| 5 | Language | **Persian-first, RTL default.** i18n structure remains extensible for future English support, but English UI is not built for MVP. |
| 6 | Customer creation during order | **Inline creation supported** (name + phone minimum) alongside the full customer management page. |
| 7 | Test database | **MySQL in Docker.** All tests run against MySQL, not SQLite. |

---

## Explicitly Out of Scope (v1.0)

These features are intentionally **not** part of the MVP. Some may be added in later versions.

| Feature | Why not now |
|---|---|
| Multi-user / team roles | MVP targets solo operators; roles add complexity |
| Multi-shop per user | One shop per user is simpler for tenant isolation |
| Online storefront / public catalog | OrderFlow is a back-office tool, not a shop builder |
| Payment gateway integration | Payments are tracked manually (cash, bank transfer) |
| Inventory / stock tracking | Adds significant complexity; most target users don't track stock |
| Product images / media uploads | File storage adds infra complexity; not essential for order management |
| Notifications (email, SMS, push) | Useful but not critical for MVP |
| WhatsApp / Instagram API integration | Future feature; MVP is manual entry |
| Import / export (CSV, Excel) | Nice-to-have, not essential |
| Multi-currency | Toman only for MVP |
| English UI | Persian-first; i18n structure is extensible but English strings are not built |
| Internationalization beyond FA | Persian is sufficient for MVP |
| Mobile app | Responsive web is the MVP; native apps later |
| Audit log / activity log | Status history covers the most critical audit need |
| Advanced analytics / BI | Basic charts cover MVP needs |
| Webhooks / API for third parties | No external integrations in MVP |
| Subscription / billing | Deployment model TBD; no self-service billing yet |
| Product variants (size, color) | Adds schema complexity; use separate products for now |
| Bulk operations | Individual CRUD is sufficient at MVP scale |
| Order editing after creation | Orders are immutable after creation for data integrity; create a new order instead |
| Refunds / returns workflow | Out of scope; cancel and re-create |
| Coupons / promo codes | Flat discount field covers basic needs |

---

## User Flows (MVP)

### Registration & First Use
1. User registers with email + password
2. System creates a shop automatically
3. User lands on the dashboard (empty state)
4. User adds their first products
5. User creates their first customer and order

### Daily Order Flow
1. Customer sends a DM/message with their order
2. Shop owner opens OrderFlow → "New Order"
3. Selects an active customer (or creates one inline — name + phone)
4. Adds products to the order, adjusts quantities and prices as needed
5. Saves the order (status: `pending`)
6. Confirms the order after verifying with customer
7. Marks as `processing` when preparing
8. Adds delivery info and tracking code
9. Marks as `shipped`, then `delivered`

### End of Day
1. Owner checks dashboard for today's summary
2. Reviews any `pending` orders that need follow-up
3. Checks reports for revenue and top products

---

## Localization Strategy

- The UI defaults to **Persian (Farsi), RTL** from day one
- The i18n file structure supports future addition of other languages, but only Persian strings are built for MVP
- All user-facing strings are externalizable (i18n-ready via `vue-i18n` with `fa.json`)
- Numbers, dates, and currency formatting respect Persian locale
- Currency is displayed as **تومان** (Toman) with no decimal places
- The backend API itself is English (endpoints, field names, error codes)

---

## Technical Constraints

- **Stack**: Laravel 13 (PHP 8.3+), Vue 3 + TypeScript, MySQL, Tailwind CSS
- **Auth**: Laravel Sanctum (token-based, SPA-compatible)
- **Environment**: Docker Compose for local development
- **Monetary values**: Integer Toman everywhere (database, API, frontend)
- **Testing**: MySQL in Docker (not SQLite)
- **Deployment**: TBD (likely a single VPS initially)
- **Data residency**: No special requirements for MVP
