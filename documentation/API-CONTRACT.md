# CarRepair API Contract

Base URL: `http://127.0.0.1:8000/api` (or `/api` via Vite dev proxy)

## Public Endpoints
- `GET /health` -> `{ "status": "ok" }`
- `GET /public/services` -> list active workshop services
- `GET /public/mechanics?date=YYYY-MM-DD&time_slot=HH:MM` -> list mechanics and live slot availability
- `GET /public/appointments/slots?date=YYYY-MM-DD` -> time slot availability
- `POST /public/appointments` -> create customer, vehicle, `Pending` repair order appointment, invoice, and online downpayment/full payment (`payment_option`: `downpayment` [50%] or `full` [100%]; `payment_channel`: `card` [validated & masked, never stored raw] or `qr` [GCash/Maya/Bank Transfer QR reference])
- `GET /public/appointments?plate_no=...&email=...` -> look up customer appointments & payment balance (supports `email` or `phone`)
- `POST /public/appointments/{repairOrder}/cancel` -> cancel a `Pending` online appointment
- `PATCH /public/appointments/{repairOrder}/reschedule` -> reschedule a `Pending` online appointment
- `POST /login` -> `{ "login": "<email-or-username>", "password": "...", "remember": true|false }` (also accepts `email`) -> `{ "token": "...", "redirect_to": "/admin/dashboard|/staff/dashboard|/mechanic/dashboard", "user": { ... } }`
- `POST /forgot-password` -> `{ "email": "..." }` -> generates 6-digit password reset code in `password_reset_tokens` and sends reset email
- `POST /reset-password` -> `{ "email": "...", "code": "123456", "password": "...", "password_confirmation": "..." }` -> verifies 6-digit code and updates hashed password

## Protected Endpoints (`Authorization: Bearer <token>`)
- `POST /logout`
- `GET /me`
- `GET|PUT /settings` (workshop preferences and per-role permission matrix; admin/manager permission required)
- `GET /audit-logs` (admin/manager only; paginated successful change activity)
- `GET /backups/download`, `POST /backups/restore` (admin only; JSON snapshot upload requires `confirmation: "RESTORE"` and replaces application records)
- `GET|POST /appointment-waitlist`, `PUT|PATCH /appointment-waitlist/{appointmentWaitlist}` (staff, advisor, manager, admin)
- `GET|POST /parts-requests`, `PUT|PATCH /parts-requests/{partsRequest}` (mechanics request; staff/advisors/managers review and issue stock on approval)
- `POST /repair-orders/{repairOrder}/work/start`, `POST /repair-orders/{repairOrder}/work/stop`, `GET /repair-orders/{repairOrder}/work/sessions`
- `GET|POST /repair-orders/{repairOrder}/photos`, `GET /repair-photos/{repairPhoto}` (authenticated private image access)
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
- `POST /repair-orders/walk-in` (authorized repair staff) creates or reuses a customer and vehicle, records a `Walk-in` repair order with inspection, selected services, optional mechanic, and estimated completion. Send a UUID `request_key` so retries return the same repair order.

## Scheduled Jobs
- `workshop:send-customer-reminders` emails customers about appointments scheduled for the next day, vehicles ready for pickup, and unpaid invoices at least seven days old. Run Laravel's scheduler for the daily 8:00 AM schedule.
- Backup downloads include customer, vehicle, repair, stock, invoice, payment, settings, and workflow records. Store downloaded files securely.

## Response Conventions
- Paginated index responses return Laravel paginator JSON (`data`, `current_page`, `last_page`, `per_page`, `total`).
- Create (`201`) and Update (`200`) responses return `{ "message": "...", "data": { ... } }`.
- Validation errors return `422` with `{ "message": "...", "errors": { ... } }`.
