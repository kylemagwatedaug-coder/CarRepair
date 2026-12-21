# CarRepair Workshop Management System

Full-stack automotive workshop management application built with **Laravel 12** (Sanctum API) and **Vue 3 + Vite + Tailwind CSS**.

## Modules
1. Authentication & Employee Management
2. Customer & Vehicle Management
3. Repair & Service Management
4. Inventory & Spare Parts Management
5. Sales & Payment Management
6. Reports & Analytics

## Local Setup

### Backend (`backend/`)
1. Copy `.env.example` to `.env` if needed and configure MariaDB/MySQL (`DB_DATABASE=car_repair`).
2. Install PHP dependencies and generate key:
   ```powershell
   composer install
   php artisan key:generate
   ```
3. Migrate and seed demo data:
   ```powershell
   php artisan migrate --seed
   php artisan serve
   ```

### Frontend (`frontend/`)
```powershell
npm install
npm run dev
```
Open `http://localhost:5173`.

For scheduled customer reminder emails, configure a real mail transport in `backend/.env` (`MAIL_MAILER=smtp` plus the provider host, port, username, password, and encryption settings), then keep Laravel's scheduler running with `php artisan schedule:work` or a system scheduler calling `php artisan schedule:run` every minute. The default `log` mailer records messages locally instead of delivering them.
