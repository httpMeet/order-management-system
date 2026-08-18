# Aipxperts Order Management System
## API Verification Report

### Environment
- **Laravel Version**: 12.0.0
- **PHP Version**: 8.3.30
- **Database**: SQLite
- **Base URL**: http://127.0.0.1:8000
- **CSRF Protection Architecture**: Scoped in `bootstrap/app.php` via `validateCsrfTokens(except: ['login', 'products*', 'orders*'])` for state-changing API endpoints, preserving CSRF protection on web browser routes.
- **Date/Time of Verification**: 2026-08-18T17:46:36+05:30

---

### Test Summary

| Category | Passed | Failed | Result |
|----------|--------|--------|--------|
| Authentication | 4 | 0 | PASS |
| Authorization | 4 | 0 | PASS |
| Products | 4 | 0 | PASS |
| Order Creation | 1 | 0 | PASS |
| Order Validation | 6 | 0 | PASS |
| Order Ownership / IDOR | 2 | 0 | PASS |
| Order Listing | 3 | 0 | PASS |
| Status Transitions | 3 | 0 | PASS |
| Stock Handling | 2 | 0 | PASS |
| Cancellation | 2 | 0 | PASS |
| Audit History | 2 | 0 | PASS |
| Price Snapshot | 1 | 0 | PASS |
| Concurrency | 1 | 0 | PASS |
| Automated Tests | 51 | 0 | PASS |

---

### Detailed API Results

| Test | Method | Endpoint | Authentication | Expected | Actual | Result | Verification Note |
|------|--------|----------|----------------|----------|--------|--------|-------------------|
| Admin Login | POST | `/login` | None | 200 | 200 | PASS | Authenticated `admin@example.com` (role: admin) |
| Customer 1 Login | POST | `/login` | None | 200 | 200 | PASS | Authenticated `customer1@example.com` (role: customer) |
| Customer 2 Login | POST | `/login` | None | 200 | 200 | PASS | Authenticated `customer2@example.com` (role: customer) |
| Invalid Login | POST | `/login` | None | 401 | 401 | PASS | Returned `{"message": "Invalid credentials."}` |
| Unauthenticated /me | GET | `/me` | None | 401 | 401 | PASS | Rejected unauthenticated access |
| Unauthenticated /products | GET | `/products` | None | 401 | 401 | PASS | Rejected unauthenticated product listing |
| Unauthenticated /orders | GET | `/orders` | None | 401 | 401 | PASS | Rejected unauthenticated order listing |
| Admin Product Listing | GET | `/products` | Admin Session | 200 | 200 | PASS | Returned all products (active + inactive) |
| Admin Product Create | POST | `/products` | Admin Session | 201 | 201 | PASS | Created product #5 (Headphones) |
| Admin Product Update | PUT | `/products/5` | Admin Session | 200 | 200 | PASS | Updated product #5 name and price |
| Admin Product Deactivate | PATCH | `/products/5/deactivate` | Admin Session | 200 | 200 | PASS | Set `is_active = false` on product #5 |
| Customer Create Product | POST | `/products` | Customer Session | 403 | 403 | PASS | Restricted to Admin |
| Customer Update Product | PUT | `/products/1` | Customer Session | 403 | 403 | PASS | Restricted to Admin |
| Customer Deactivate Product | PATCH | `/products/1/deactivate` | Customer Session | 403 | 403 | PASS | Restricted to Admin |
| Customer Status Update | PATCH | `/orders/1/status` | Customer Session | 403 | 403 | PASS | Restricted to Admin |
| Customer Order Creation | POST | `/orders` | Customer 1 Session | 201 | 201 | PASS | Created Order #1 with pending status and server calculation |
| Empty Items Validation | POST | `/orders` | Customer 1 Session | 422 | 422 | PASS | Rejected empty items array |
| Nonexistent Product | POST | `/orders` | Customer 1 Session | 422 | 422 | PASS | Rejected invalid `product_id` |
| Zero Quantity | POST | `/orders` | Customer 1 Session | 422 | 422 | PASS | Rejected quantity < 1 |
| Excessive Quantity | POST | `/orders` | Customer 1 Session | 422 | 422 | PASS | Rejected quantity exceeding available stock |
| Inactive Product Order | POST | `/orders` | Customer 1 Session | 422 | 422 | PASS | Rejected order with inactive product |
| Duplicate Product IDs | POST | `/orders` | Customer 1 Session | 201 | 201 | PASS | Combined duplicate item quantities into single order item |
| Customer IDOR Prevention | GET | `/orders/1` | Customer 2 Session | 403 | 403 | PASS | Denied Customer 2 access to Customer 1's order |
| Customer 1 Order List | GET | `/orders` | Customer 1 Session | 200 | 200 | PASS | Returned only Customer 1's orders |
| Customer 2 Order List | GET | `/orders` | Customer 2 Session | 200 | 200 | PASS | Returned only Customer 2's orders |
| Admin Order List | GET | `/orders` | Admin Session | 200 | 200 | PASS | Returned all orders across all customers |
| Customer 1 Order Details | GET | `/orders/1` | Customer 1 Session | 200 | 200 | PASS | Returned order #1 details with item snapshots |
| Admin Order Details | GET | `/orders/1` | Admin Session | 200 | 200 | PASS | Admin allowed to view Order #1 |
| Status PENDING -> CONFIRMED | PATCH | `/orders/1/status` | Admin Session | 200 | 200 | PASS | Updated status, locked product rows, deducted stock, recorded audit |
| Status CONFIRMED -> COMPLETED | PATCH | `/orders/1/status` | Admin Session | 200 | 200 | PASS | Updated status to completed, stock unchanged, recorded audit |
| Status PENDING -> CANCELLED | PATCH | `/orders/2/status` | Admin Session | 200 | 200 | PASS | Cancelled order, stock unchanged, recorded audit |
| Status CONFIRMED -> CANCELLED | PATCH | `/orders/3/status` | Admin Session | 200 | 200 | PASS | Cancelled confirmed order, restored exact deducted stock |
| Invalid Transition | PATCH | `/orders/1/status` | Admin Session | 422 | 422 | PASS | Rejected `COMPLETED` -> `CANCELLED` transition |
| Insufficient Stock Confirm | PATCH | `/orders/4/status` | Admin Session | 422 | 422 | PASS | Rejected confirmation when stock insufficient after lock |
| Price Snapshot Verification | GET | `/orders/1` | Customer 1 Session | 200 | 200 | PASS | Historical `unit_price` remained 800.00 after product updated to 1200.00 |

---

### Business Logic Verification

- **Server-Side Price Calculation**: All subtotals and total amounts are calculated strictly on the server using database product prices. Client inputs attempting price or total manipulation are ignored.
- **Product Snapshotting**: Order items store `product_name`, `unit_price`, `quantity`, and `subtotal` at order creation time. Subsequent updates to product names or prices leave historical order items intact.
- **Duplicate Product Handling**: Multiple line items referencing the same `product_id` are automatically combined before stock validation and order item creation.
- **Inactive Product Rejection**: Products with `is_active = false` cannot be ordered or viewed by customers.
- **Quantity & Stock Validation**: Stock availability is validated both at order creation time and re-validated inside atomic database transactions during order confirmation.
- **Order Ownership & IDOR Protection**: `OrderPolicy` enforces user-level scoping. Customers can only view their own orders (`GET /orders/{order}` returns 403 for non-owners).
- **Admin Order Visibility**: Administrators can list all orders (`GET /orders`) and view any order details.
- **Status Transition Rules**: Validated strictly via `OrderStatus::canTransitionTo()` allowing only `PENDING` → `CONFIRMED`/`CANCELLED` and `CONFIRMED` → `COMPLETED`/`CANCELLED`.
- **Stock Deduction & Restoration**: Stock is deducted upon `CONFIRMED` status update and restored upon `CANCELLED` of a confirmed order. Stock remains untouched upon order creation or `PENDING` cancellation.
- **Transaction Rollback & Row Locking**: `OrderController::updateStatus()` uses `DB::transaction()` with `Product::whereIn(...)->lockForUpdate()` and refreshes order status inside the transaction to prevent race conditions and over-selling.
- **Audit History**: `OrderStatusHistory` entries recording `order_id`, `user_id`, `field`, `old_value`, `new_value`, and `created_at` are persisted for every successful status transition. Failed transitions generate no audit logs.

---

### Automated Test Result

Executed: `php artisan test --compact`

```text
...................................................

Tests:    51 passed (164 assertions)
Duration: 2.82s
```

---

### Issues Found

No issues found during API verification.

---

### Final Verdict

**PASS**
