# Order Management System

A Laravel-based Order Management System developed as a practical development assignment for **Aipxperts Pvt Ltd**.

The application provides role-based functionality for customers and administrators to manage products, create orders, process order statuses, maintain stock correctly, and preserve order history.

The primary focus of the implementation is **business logic, data integrity, authorization, stock handling, and test coverage rather than visual design**.

---

## Features

### Customer

- Login
- View available products
- Create orders with one or more products
- Specify quantity for each product
- View calculated order total
- View their own orders
- View their own order details
- Cannot access another customer's orders
- Cannot modify order status
- Cannot order inactive products
- Cannot order more than the available stock

### Administrator

- Login
- Add products
- Update products
- Deactivate products
- View all products
- View all customer orders
- View order details
- Update order status
- Cancel orders
- View order status history

### Order Processing

Supported order flow:

```text
PENDING → CONFIRMED → COMPLETED
    ↓          ↓
CANCELLED   CANCELLED
```

Invalid transitions are rejected.

Examples:

- PENDING → COMPLETED ❌
- COMPLETED → CANCELLED ❌
- COMPLETED → PENDING ❌
- CANCELLED → CONFIRMED ❌
- CANCELLED → PENDING ❌

### Stock Management

Stock is handled according to the order lifecycle.

#### Order Creation
Creating an order does not deduct stock. The order initially has `PENDING` status.

#### Order Confirmation
When an administrator confirms an order (`PENDING → CONFIRMED`), the requested quantity is deducted from the product's available quantity.

#### Order Cancellation
If a confirmed order is cancelled (`CONFIRMED → CANCELLED`), the previously deducted quantity is restored. If a pending order is cancelled (`PENDING → CANCELLED`), no stock change occurs because stock was never deducted.

#### Stock Safety
Stock updates are performed inside a database transaction using row-level locking:
```php
->lockForUpdate()
```
The current stock is re-checked after acquiring the lock. This prevents available quantity from becoming negative when multiple requests attempt to confirm orders using the same remaining stock.

If stock is insufficient, HTTP 422 is returned and the transaction is rolled back.

### Order Data Integrity

Order items store a snapshot of the product information at the time the order is created.

For example:
- Product price when ordered: ₹500
- Product price changed later: ₹600

The existing order continues to show **Unit Price: ₹500**.

The order item stores:
- Product ID
- Product name
- Unit price
- Quantity
- Subtotal

Therefore, later changes to the product do not modify historical order information.

### Order History

Important order status changes are recorded in `order_status_histories`.

Each history record contains:
- Order ID
- User ID
- Field changed
- Previous value
- New value
- Date and time

Example:
```text
Order #15
pending → confirmed
Changed by: Admin
Date: 2026-08-18 14:30:00
```

Invalid transitions do not create history records.

### Authorization

The application has two roles:
- `admin`
- `customer`

#### Customer permissions
Customers can:
- Create orders
- List their own orders
- View their own order details

Customers cannot:
- Manage products
- View another customer's order
- Modify order status
- Cancel orders directly

#### Administrator permissions
Administrators can:
- Manage products
- View all orders
- View order details
- Update order status
- Cancel orders

Unauthorized access returns **HTTP 403 Forbidden**. Unauthenticated requests return **HTTP 401 Unauthorized**.

### IDOR Protection

Order access is protected through authorization policies (`OrderPolicy`).

For example:
- Customer 1 → Customer 1 Order ✅
- Customer 1 → Customer 2 Order ❌ 403
- Admin → Customer 1 Order ✅

This prevents customers from accessing another customer's order simply by changing the order ID in the URL.

---

## API Endpoints

Base URL:
```text
http://127.0.0.1:8000
```

### API Documentation (Swagger / OpenAPI)

Interactive Swagger UI documentation is available when running the server:
- **Swagger UI Page**: [http://127.0.0.1:8000/docs](http://127.0.0.1:8000/docs)
- **OpenAPI 3.0 Specification**: [http://127.0.0.1:8000/openapi.json](http://127.0.0.1:8000/openapi.json)

For offline viewing, complete markdown documentation is provided in [API_DOCUMENTATION.md](API_DOCUMENTATION.md).

### Authentication

#### Login
`POST /login`

Example:
```json
{
    "email": "admin@example.com",
    "password": "password"
}
```

#### Current User
`GET /me` *(Requires authentication)*

#### Logout
`POST /logout` *(Requires authentication)*

---

### Products

#### List Products
`GET /products` *(Requires authentication)*

#### View Product
`GET /products/{product}` *(Requires authentication)*

#### Create Product
`POST /products` *(Administrator only)*

Example:
```json
{
    "name": "Keyboard",
    "price": 800,
    "available_quantity": 10,
    "is_active": true
}
```

#### Update Product
`PUT /products/{product}` *(Administrator only)*

#### Deactivate Product
`PATCH /products/{product}/deactivate` *(Administrator only)*

---

### Orders

#### Create Order
`POST /orders` *(Customer only)*

Example:
```json
{
    "items": [
        {
            "product_id": 1,
            "quantity": 2
        },
        {
            "product_id": 2,
            "quantity": 1
        }
    ]
}
```

The server calculates unit prices, subtotals, and total order amount. Client-supplied totals and prices are not trusted.

#### List Orders
`GET /orders`

Behavior depends on the authenticated user:
- Customer → Their own orders only
- Admin → All orders

#### View Order
`GET /orders/{order}` *(Authorization enforced)*

#### Update Order Status
`PATCH /orders/{order}/status` *(Administrator only)*

Example:
```json
{
    "status": "confirmed"
}
```

Supported statuses: `pending`, `confirmed`, `completed`, `cancelled`.

---

## Validation & Error Handling

The application handles invalid requests with appropriate HTTP responses.

| Situation | Response |
|-----------|----------|
| Unauthenticated request | 401 |
| Unauthorized role | 403 |
| Customer accesses another customer's order | 403 |
| Invalid request validation | 422 |
| Inactive product in order | 422 |
| Requested quantity exceeds stock | 422 |
| Insufficient stock during confirmation | 422 |
| Invalid order status transition | 422 |

Example invalid transition response:
```json
{
    "message": "Invalid order status transition."
}
```

Example insufficient stock response:
```json
{
    "message": "Insufficient stock for one or more products."
}
```

---

## Requirements

- PHP 8.2 or higher
- Composer
- SQLite extension enabled in PHP
- Laravel application dependencies

---

## Installation & Setup

### 1. Clone the Repository
```bash
git clone <repository-url>
cd <project-directory>
```

### 2. Install Dependencies
```bash
composer install
```

### 3. Configure Environment

Copy the example environment file:
```bash
cp .env.example .env
```
*(On Windows PowerShell, use `copy .env.example .env` if `cp` is unavailable).*

Generate the application key:
```bash
php artisan key:generate
```

### 4. Database Setup

Create an empty SQLite database file:
```bash
touch database/database.sqlite
```
*(On Windows PowerShell: `New-Item -ItemType File -Path database\database.sqlite`)*

Ensure `.env` contains:
```ini
DB_CONNECTION=sqlite
```

### 5. Run Migrations and Seed Database
```bash
php artisan migrate:fresh --seed
```
This creates all required database tables and seeded development users.

### 6. Start the Application
```bash
php artisan serve
```

The application will be accessible at:
```text
http://127.0.0.1:8000
```

---

## Seeded Credentials

| Role | Name | Email | Password |
|------|------|-------|----------|
| Administrator | Admin | `admin@example.com` | `password` |
| Customer | Customer One | `customer1@example.com` | `password` |
| Customer | Customer Two | `customer2@example.com` | `password` |

*These credentials are provided for local development and assessment testing.*

---

## Running Tests

Run the complete automated test suite:
```bash
php artisan test --compact
```

Current verification result:
- **Tests**: 51 passed
- **Assertions**: 164
- **Failures**: 0

The test suite covers:
- Authentication
- Role authorization
- Product management
- Order creation
- Order validation
- Order listing
- Order ownership
- IDOR protection
- Order status transitions
- Stock deduction
- Stock restoration
- Insufficient stock handling
- Transaction rollback
- Product price/name snapshots
- Audit history
- Authorization failures

---

## API Verification

In addition to automated feature tests, all API endpoints were verified using live HTTP requests with `curl`.

The verification covered:
- Login
- Authentication/session handling
- `/me`
- Product CRUD & Deactivation
- Order creation & server-side price calculation
- Customer and Admin order listing & details
- IDOR protection
- Order status transitions (`CONFIRMED`, `COMPLETED`, `CANCELLED`)
- Stock deduction & restoration
- Invalid status transitions
- Insufficient stock handling
- Audit history

Detailed results are documented in [API_VERIFICATION_REPORT.md](API_VERIFICATION_REPORT.md).

---

## Business Rules

1. **Stock is deducted on confirmation**: Stock is not reserved when an order is created. It is deducted when an admin confirms the order (`PENDING → CONFIRMED`).
2. **Product deactivation**: A product can become inactive after an order is placed. Existing orders remain valid because order items store their own snapshot. Inactive products cannot be used in new orders.
3. **Completed orders**: Completed orders cannot be cancelled or moved back to an earlier status.
4. **Cancelled orders**: Cancelled orders cannot be confirmed or completed.
5. **Duplicate products**: Duplicate products in an order request are automatically combined before stock validation and total calculation.
6. **Server-side calculations**: Prices, subtotals, totals, and status values supplied by clients are not trusted and are calculated server-side.

---

## Project Structure

```text
app/
├── Enums/
│   └── OrderStatus.php
├── Http/
│   ├── Controllers/
│   │   ├── AuthController.php
│   │   ├── OrderController.php
│   │   └── ProductController.php
│   └── Requests/
│       ├── StoreOrderRequest.php
│       ├── StoreProductRequest.php
│       └── UpdateProductRequest.php
├── Models/
│   ├── Order.php
│   ├── OrderItem.php
│   ├── OrderStatusHistory.php
│   ├── Product.php
│   └── User.php
└── Policies/
    ├── OrderPolicy.php
    └── ProductPolicy.php

database/
├── migrations/
└── seeders/

routes/
└── web.php

tests/
└── Feature/
    ├── AuthAndAuthorizationTest.php
    ├── OrderCreationTest.php
    ├── OrderProcessingTest.php
    └── ProductManagementTest.php

API_VERIFICATION_REPORT.md
README.md
```

---

## Technical Decisions

The implementation uses:
- Laravel 12
- PHP 8.3
- Eloquent ORM
- Database transactions (`DB::transaction`)
- Row-level database locking (`lockForUpdate`)
- Laravel authorization policies (`OrderPolicy`, `ProductPolicy`)
- Form request validation
- String-backed enum order statuses (`OrderStatus`)
- PHPUnit Feature tests
- Live HTTP API verification

---

## Verification Status

| Component | Status | Details |
|-----------|--------|---------|
| Automated Tests | **PASSED** | 51 / 51 PASSED (164 assertions) |
| API Verification | **PASSED** | Live curl verification clean |
| Business Logic | **VERIFIED** | All rules implemented & tested |
| Authorization | **VERIFIED** | Roles & IDOR protection active |
| Stock Handling | **VERIFIED** | Row-locking & transactions safe |
| Order History | **VERIFIED** | Audit records tracked |

---

## Assignment Details

Developed for: **Aipxperts Pvt Ltd**  
Requirement: **Order Management System (Practical Development Assignment)**
