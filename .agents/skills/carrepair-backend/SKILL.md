---
name: carrepair-backend
description: Build and maintain the CarRepair Laravel backend for the six approved modules.
---
# CarRepair Laravel Backend Skill
- Existing backend is Laravel/PHP. Do not replace the existing Laravel project.
- Inspect Laravel version, composer dependencies, current migrations, models, routes, and auth before changes.
- Main modules: Authentication & Employee Management; Customer & Vehicle Management; Repair & Service Management; Inventory & Spare Parts Management; Sales & Payment Management; Reports & Analytics.
- Keep appointments, diagnosis, mechanic assignment, suppliers, service lines, parts used, invoice and payments as supporting features in those modules.
- Use Form Request validation, Eloquent relationships, database transactions for financial/stock changes, pagination, and consistent JSON responses.
- Never store plaintext passwords. Use Laravel hashing and established authentication.
- Do not delete historical financial records; use audited reversals/refunds.
- Enforce authorization in Laravel policies/middleware; hiding frontend buttons is not security.
- Test migrations on a backup/development database before applying to the user's database.
