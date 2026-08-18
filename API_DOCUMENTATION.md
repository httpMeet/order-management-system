# Order Management System - API Documentation

This document provides OpenAPI 3.0 API specifications for the Order Management System developed for **Aipxperts Pvt Ltd**.

---

## Interactive Swagger UI

The application serves interactive Swagger UI documentation at:

```text
http://127.0.0.1:8000/docs
```

The raw OpenAPI 3.0 JSON specification is available at:

```text
http://127.0.0.1:8000/openapi.json
```

---

## Business Rules Summary

1. **Active Products Only**: Customers can only create orders referencing active products (`is_active = true`).
2. **Stock Availability**: Requested item quantity cannot exceed product's `available_quantity`.
3. **Server-Side Calculation**: Unit prices, line item subtotals, and total order amounts are calculated server-side.
4. **Historical Price Snapshot**: Product `name` and `unit_price` are snapshotted into `order_items` at creation time.
5. **Stock Deduction**: Stock is deducted upon `PENDING` → `CONFIRMED` transition.
6. **Stock Restoration**: Stock is restored upon `CONFIRMED` → `CANCELLED` transition.
7. **Pending Cancellation**: `PENDING` → `CANCELLED` does not modify stock.
8. **Transition Validation**: Invalid status transitions return HTTP 422.
9. **Customer Scope**: Customers can only view their own orders (`GET /orders` & `GET /orders/{id}`).
10. **Admin Scope**: Administrators can view all orders across all customers.
11. **Role Restriction**: Customers cannot modify order statuses or manage products.
12. **Audit History**: All successful status transitions record an audit log in `order_status_histories`.

---

## Endpoints Specification

### Authentication

#### `POST /login`
- **Summary**: Authenticate Administrator or Customer.
- **Authentication**: None.
- **Request Body**:
  ```json
  {
    "email": "admin@example.com",
    "password": "password"
  }
  ```
- **Responses**:
  - `200 OK`: `{"message": "Authenticated successfully.", "user": {...}}`
  - `401 Unauthorized`: `{"message": "Invalid credentials."}`

#### `GET /me`
- **Summary**: Retrieve current authenticated user profile.
- **Authentication**: Required (Session).
- **Responses**:
  - `200 OK`: `{"user": {"id": 1, "name": "Admin", "email": "admin@example.com", "role": "admin"}}`
  - `401 Unauthorized`: `{"message": "Unauthenticated."}`

#### `POST /logout`
- **Summary**: Terminate current session.
- **Authentication**: Required (Session).
- **Responses**:
  - `200 OK`: `{"message": "Logged out successfully."}`

---

### Products

#### `GET /products`
- **Summary**: List products.
- **Authentication**: Required.
- **Access**:
  - Customer: Sees active products (`is_active = true`).
  - Admin: Sees all products (active + inactive).
- **Responses**:
  - `200 OK`: `{"products": [...]}`

#### `GET /products/{id}`
- **Summary**: View single product details.
- **Authentication**: Required.
- **Responses**:
  - `200 OK`: `{"product": {...}}`
  - `404 Not Found`: If product does not exist or is inactive for customer.

#### `POST /products`
- **Summary**: Create new product.
- **Authentication**: Required.
- **Role**: Administrator only.
- **Request Body**:
  ```json
  {
    "name": "Keyboard",
    "price": 800,
    "available_quantity": 10,
    "is_active": true
  }
  ```
- **Responses**:
  - `201 Created`: `{"message": "Product created successfully.", "product": {...}}`
  - `403 Forbidden`: `{"message": "Forbidden."}` (Customer)
  - `422 Unprocessable Content`: Validation errors.

#### `PUT /products/{id}`
- **Summary**: Update product.
- **Authentication**: Required.
- **Role**: Administrator only.
- **Responses**:
  - `200 OK`: `{"message": "Product updated successfully.", "product": {...}}`
  - `403 Forbidden`: Non-Admin.

#### `PATCH /products/{id}/deactivate`
- **Summary**: Deactivate product (`is_active = false`).
- **Authentication**: Required.
- **Role**: Administrator only.
- **Responses**:
  - `200 OK`: `{"message": "Product deactivated successfully."}`
  - `403 Forbidden`: Non-Admin.

---

### Orders

#### `POST /orders`
- **Summary**: Create new order.
- **Authentication**: Required.
- **Role**: Customer only.
- **Request Body**:
  ```json
  {
    "items": [
      { "product_id": 1, "quantity": 2 },
      { "product_id": 2, "quantity": 1 }
    ]
  }
  ```
- **Responses**:
  - `201 Created`: Order created with `PENDING` status.
  - `403 Forbidden`: Non-Customer.
  - `422 Unprocessable Content`: Inactive product, quantity > stock, or empty items.

#### `GET /orders`
- **Summary**: List orders.
- **Authentication**: Required.
- **Access**:
  - Customer: Returns customer's own orders only.
  - Admin: Returns all orders across all customers.
- **Responses**:
  - `200 OK`: `{"orders": [...]}`

#### `GET /orders/{id}`
- **Summary**: View order details.
- **Authentication**: Required.
- **Access**: Owner customer or Administrator.
- **Responses**:
  - `200 OK`: Order details with line items and status history.
  - `403 Forbidden`: Customer attempting to access another customer's order (IDOR Protection).

#### `PATCH /orders/{id}/status`
- **Summary**: Update order status.
- **Authentication**: Required.
- **Role**: Administrator only.
- **Request Body**:
  ```json
  {
    "status": "confirmed"
  }
  ```
- **Allowed Values**: `pending`, `confirmed`, `completed`, `cancelled`.
- **Responses**:
  - `200 OK`: Status updated successfully.
  - `403 Forbidden`: Non-Admin.
  - `422 Unprocessable Content`: Invalid status transition or insufficient stock.
