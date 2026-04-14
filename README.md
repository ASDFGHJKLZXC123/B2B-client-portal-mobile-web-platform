# B2B Platform

A full-stack B2B financial services platform consisting of a **Laravel 13 REST API + admin portal** and a **React Native mobile app** (Expo SDK 52).

---

## Architecture Overview

```
B2B/
├── backend/     Laravel 13 API + Livewire admin panel
└── mobile/      React Native 0.76 (Expo SDK 52) client
```

**Backend** serves two audiences:
- Mobile clients via a versioned JSON API (`/api/v1/...`) authenticated with JWT
- Internal staff via a web admin panel (`/admin/...`) authenticated with Laravel sessions

**Mobile** is a native iOS/Android app that consumes the API. It handles token storage, silent refresh, and deep-linking to PDF downloads.

---

## Tech Stack

### Backend
| Layer | Technology |
|---|---|
| Framework | Laravel 13 / PHP 8.3 |
| Auth (API) | `tymon/jwt-auth` v2.3 |
| Auth (Admin) | Laravel session guard |
| Roles & permissions | `spatie/laravel-permission` v7.3 |
| Realtime admin UI | `livewire/livewire` v3.0 |
| PDF generation | `barryvdh/laravel-dompdf` v3.1 |
| Queue / scheduler | Laravel queues (database driver) |
| Database (dev) | SQLite |
| Tests | PHPUnit 12 |

### Mobile
| Layer | Technology |
|---|---|
| Framework | React Native 0.76.9 / Expo SDK 52 |
| Navigation | React Navigation v6 (native stack) |
| Server state | TanStack Query v5 |
| Client state | Zustand v5 |
| HTTP | Axios with JWT interceptors |
| Secure storage | `react-native-keychain` |
| Language | TypeScript |

---

## Features

### Mobile App
- **Authentication** — login, registration, auto token refresh (silent), logout
- **Account summary** — balance, status badge, account number
- **Transactions** — paginated list with pull-to-refresh, detail view
- **Statements** — request a PDF statement for any date range, track generation status, download when ready
- **Notifications** — unread-first list, mark read, mark all read, dismiss
- **Profile** — view/edit name & email, change password

### Admin Portal (`/admin`)
- **Dashboard** — user count, account stats, recent activity
- **User management** — list, view, deactivate/reactivate, reset password, manual sync
- **Account management** — list, view individual accounts with full transaction history
- **Sync status** — live view of third-party provider sync logs, manual "Sync now" trigger
- **Reports** — generate daily transaction CSV or monthly account summary CSV, download when ready

### Backend Services
- **Third-party provider sync** — incremental polling every 15 minutes via `provider:sync --all`, manual trigger available
- **Webhook receiver** — HMAC-SHA256 signature verification, replay protection via idempotency key
- **Queue-backed jobs** — PDF statement generation, CSV report generation, notification dispatch
- **Transaction alerts** — email + in-app notification when a transaction exceeds the configured threshold
- **Scheduled reports** — daily CSV at 01:00, monthly summary on the 1st at 02:00

---

## Getting Started

### Prerequisites
- PHP 8.3+, Composer
- Node.js 20+, npm
- Xcode (iOS simulator) or Android Studio (Android emulator)

---

### Backend Setup

```bash
cd B2B/backend

# 1. Install PHP dependencies (includes dompdf)
composer install

# 2. Copy environment file and generate app key
cp .env.example .env
php artisan key:generate

# 3. Create the SQLite database file
touch database/database.sqlite

# 4. Run all migrations and seed test data
php artisan migrate:fresh --seed
```

#### Start development servers

```bash
# Runs API server + queue worker + log viewer + Vite in one command
composer dev
```

Or start each service individually:

```bash
php artisan serve              # API on http://localhost:8000
php artisan queue:listen       # Process queued jobs
npm run dev                    # Vite asset compilation
```

#### Environment variables (`.env`)

| Variable | Description | Default |
|---|---|---|
| `APP_KEY` | Laravel encryption key | generated |
| `APP_URL` | Backend URL (used for download links) | `http://localhost:8000` |
| `PAYMENT_PROVIDER_BASE_URL` | Third-party provider API base URL | — |
| `PAYMENT_PROVIDER_API_KEY` | Provider API key | — |
| `PAYMENT_PROVIDER_WEBHOOK_SECRET` | HMAC secret for webhook verification | — |
| `TRANSACTION_ALERT_THRESHOLD` | Minimum amount (in account currency) that triggers a `TransactionAlert` notification | `1000` |

---

### Mobile Setup

```bash
cd B2B/mobile

# Install dependencies
npm install

# Start with iOS simulator
npx expo start --ios

# Or Android
npx expo start --android
```

#### API base URL

Edit `src/config/env.ts` and set `BASE_URL` to your backend address.  
For the iOS simulator connecting to a local server use `http://127.0.0.1:8000/api/v1`.

---

## Test Accounts

Seeded by `php artisan migrate:fresh --seed`. All accounts share the same password.

| Role | Email | Password |
|---|---|---|
| Admin | `admin@example.com` | `password` |
| Manager | `manager@example.com` | `password` |
| Client | `client@example.com` | `password` |

The client account is seeded with **55 transactions**. Admin and manager each have 10.

---

## API Reference

All endpoints are prefixed `/api/v1`. JWT token must be passed as `Authorization: Bearer <token>` unless noted.

### Auth
| Method | Endpoint | Auth | Description |
|---|---|---|---|
| `POST` | `/auth/register` | Public | Create account, returns JWT |
| `POST` | `/auth/login` | Public | Login, returns JWT |
| `POST` | `/auth/logout` | JWT | Invalidate token |
| `POST` | `/auth/refresh` | JWT | Rotate token |
| `GET` | `/auth/me` | JWT | Current user profile |

### Account
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/account` | Account summary (balance, status) |
| `GET` | `/account/transactions` | Paginated transaction list |
| `GET` | `/account/transactions/{id}` | Single transaction |
| `GET` | `/account/profile` | User profile |
| `PATCH` | `/account/profile` | Update name / email |
| `POST` | `/account/change-password` | Change password |

### Documents
| Method | Endpoint | Description |
|---|---|---|
| `POST` | `/documents/statements` | Request PDF statement (`from`, `to` required) — returns 202 |
| `GET` | `/documents` | List user's documents |
| `GET` | `/documents/{id}` | Single document metadata |
| `GET` | `/documents/{id}/download` | Stream PDF (409 if pending, 410 if expired) |

### Notifications
| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/notifications` | Paginated list (unread first), includes `meta.unread_count` |
| `POST` | `/notifications/read-all` | Mark all as read |
| `POST` | `/notifications/{id}/read` | Mark single as read |
| `DELETE` | `/notifications/{id}` | Dismiss notification |

### Webhooks
| Method | Endpoint | Auth | Description |
|---|---|---|---|
| `POST` | `/webhooks/payment-provider` | HMAC signature | Receive provider events |

---

## Project Structure

```
B2B/backend/
├── app/
│   ├── Exceptions/Payments/     Typed provider exception hierarchy
│   ├── Http/
│   │   ├── Controllers/Api/V1/  Mobile API controllers
│   │   ├── Controllers/Admin/   Admin panel controllers
│   │   ├── Middleware/          JWT auth, webhook signature, role checks
│   │   └── Resources/           JSON API transformers
│   ├── Jobs/                    Queue-backed jobs (sync, PDF, CSV, notifications)
│   ├── Models/                  Eloquent models
│   ├── Notifications/           StatementReady, TransactionAlert, AccountStatusChanged
│   └── Services/
│       ├── Auth/JwtService.php
│       └── ThirdParty/ProviderClient.php
├── database/
│   ├── migrations/              17 migrations
│   ├── seeders/                 Roles, permissions, test users & accounts
│   └── factories/               Account, Transaction, Document, Report factories
├── resources/views/
│   ├── admin/                   Blade templates for admin panel
│   ├── livewire/admin/          Livewire components (tables, modals)
│   └── documents/statement.blade.php  PDF template
└── routes/
    ├── api.php                  Mobile API routes
    ├── admin.php                Admin panel routes
    └── console.php              Scheduled tasks

B2B/mobile/src/
├── api/          Axios API clients (auth, account, documents, notifications)
├── config/       Environment config (BASE_URL)
├── navigation/   React Navigation stack
├── screens/
│   ├── Auth/     Login, Register
│   └── Account/  AccountSummary, TransactionList, TransactionDetail,
│                 Profile, EditProfile, ChangePassword,
│                 Documents, Notifications
├── services/     Keychain token storage
├── store/        Zustand auth store
├── types/        Shared TypeScript types
└── utils/        formatCurrency, formatDate, formatDateTime, logger
```

---

## Roles & Permissions

| Permission | Client | Manager | Admin |
|---|---|---|---|
| `view accounts` | ✓ | ✓ | ✓ |
| `manage accounts` | — | ✓ | ✓ |
| `view documents` | ✓ | ✓ | ✓ |
| `manage documents` | — | ✓ | ✓ |
| `view reports` | — | ✓ | ✓ |
| `manage users` | — | — | ✓ |

---

## Running Tests

```bash
cd B2B/backend
composer test
```

Test coverage includes: auth flows, account access control, document lifecycle (202 → pending → ready → download), notification isolation, report generation and CSV content, webhook signature verification and replay protection.
