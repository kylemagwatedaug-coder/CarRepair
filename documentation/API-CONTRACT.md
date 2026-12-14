# CarRepair API Contract

Base URL: `http://127.0.0.1:8000/api` (or `/api` via Vite dev proxy)

## Public Endpoints
- `GET /health` -> `{ "status": "ok" }`
- `GET /public/services` -> list active workshop services
- `GET /public/appointments/slots?date=YYYY-MM-DD` -> time slot availability
- `POST /public/appointments` -> create customer, vehicle, and `Pending` repair order appointment
- `GET /public/appointments?plate_no=...&email=...` -> look up customer appointments (supports `email` or `phone`)
- `POST /login` -> `{ "email": "...", "password": "..." }` -> `{ "token": "...", "user": { ... } }`

## Protected Endpoints (`Authorization: Bearer <token>`)
- `POST /logout`
- `GET /me`
- `GET|POST /users`, `GET|PUT|PATCH|DELETE /users/{user}` (admin/manager only)
- `GET|POST /employees`, `GET|PUT|PATCH|DELETE /employees/{employee}`
- `GET|POST /customers`, `GET|PUT|PATCH|DELETE /customers/{customer}`
- `GET|POST /vehicles`, `GET|PUT|PATCH|DELETE /vehicles/{vehicle}`
- `GET|POST /services`, `GET|PUT|PATCH|DELETE /services/{service}`
- `GET|POST /repair-orders`, `GET|PUT|PATCH|DELETE /repair-orders/{repairOrder}` (supports optional `services` and `parts` line-item arrays, plus `?appointments_only=1` filter)
- `PATCH /repair-orders/{repairOrder}/status`
- `POST /repair-orders/{repairOrder}/confirm` -> marks repair order `Confirmed`, optionally assigns `mechanic_id`, and sends confirmation email to customer's email address
- `GET|POST /parts`, `GET|PUT|PATCH|DELETE /parts/{part}`
- `POST /parts/{part}/stock-adjustment` with `{ "change": 5, "reason": "Stock received" }`
- `GET|POST /suppliers`, `GET|PUT|PATCH|DELETE /suppliers/{supplier}`
- `GET|POST /invoices`, `GET|PUT|PATCH|DELETE /invoices/{invoice}`
- `GET|POST /payments`, `GET /payments/{payment}` (payments are immutable; `PUT`/`PATCH`/`DELETE` return `409`)
- `POST /payments/{payment}/reverse` with `{ "reason": "..." }` (audited reversal)
- `GET /reports/dashboard`, `GET /reports/sales`, `GET /reports/repairs`, `GET /reports/inventory`

## Response Conventions
- Paginated index responses return Laravel paginator JSON (`data`, `current_page`, `last_page`, `per_page`, `total`).
- Create (`201`) and Update (`200`) responses return `{ "message": "...", "data": { ... } }`.
- Validation errors return `422` with `{ "message": "...", "errors": { ... } }`.
