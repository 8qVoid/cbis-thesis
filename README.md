# Centralized Blood Inventory System

A Laravel-based thesis system for Philippine Red Cross blood inventory, donation events, donor records, and patient blood reservations across multiple Negros Occidental branches.

Blood inventory and patient reservation processing belong exclusively to the Bacolod main chapter. Branch Facilitators organize activities and propose locations for QAO approval; branches do not store or manage blood units.

## Core Features

- Blood inventory managed only at the Bacolod main chapter
- Four blood components: whole blood, packed red blood cells, platelet concentrate, and fresh frozen plasma
- Donation and bloodletting records
- Donor blood requests with a required doctor's blood request/prescription and an ID that can be uploaded or reused from the account; staff approval deducts eligible stock and records the release
- Event scheduling with QAO approval before map publication
- Low-stock, reservation, and event-review notifications
- Facility-specific summaries and QAO report exports
- Public facility and approved-event map
- One Donor account for donation history, appointments, and blood requests

## Role Access

### Quality Assurance Officer (QAO)

Can:

- Monitor the Bacolod main chapter inventory
- Receive low-stock and new-reservation notifications
- View reservation status without processing the request
- Create activities with automatic approval and public map visibility when current/upcoming and active
- Review and approve or reject Facilitator event map publication
- Manage facilities, blood-bank locations, and staff accounts
- View limited donor information
- Select inventory, donations, releases, and/or reservations for PDF/Excel export, with detailed rows, totals, or both

Cannot:

- Approve, reject, or fulfill patient blood reservations
- Add operational donation or release transactions for a facility
- View private patient reservation documents
- View detailed donor medical information

### Blood Bank Staff (BBS)

Can:

- Work with the Bacolod main chapter's records and inventory; BBS accounts cannot be assigned to branches
- View detailed donor records
- Manage donation, bloodletting, inventory, and blood-release transactions
- Review patient requirements and approve, reject, or fulfill blood reservations
- Monitor their facility's stock and receive low-stock notifications
- Request inventory summaries or records for QAO approval, then download approved PDF and protected Excel copies

Cannot:

- Access another facility's inventory or records
- Export reports directly without QAO approval
- Create or publish map pins
- Approve event map publication
- Manage system roles or staff accounts

### Event Facilitator

Can:

- Create and manage event schedules for their assigned facility
- Propose an event location and map coordinates
- Receive event approval or rejection notifications
- Maintain their facility's event information

Cannot:

- Publish an event location without QAO approval
- Process patient blood reservations
- Manage blood inventory, releases, donor medical records, or staff accounts
- Generate reports

### Donor

Can:

- Register and sign in using a public account
- Maintain a donor profile
- View public facilities and approved donation events
- Register for or cancel registration to an eligible event
- View their donation-related information

Cannot:

- Access staff dashboards or internal inventory management
- Process reservations, events, or facility records

### Patient

Can:

- Register and sign in using a public account
- Submit a blood reservation to the Bacolod main chapter
- Save an ID during registration, later from the profile, or with a blood reservation
- Reuse the saved ID for later reservations; upload a doctor's blood request/prescription for each reservation
- View reservation status and receive status notifications
- Maintain their patient profile

Cannot:

- Approve or process their own reservation
- View internal inventory quantities or other patients' records

## Donor Accounts

A person uses one Donor account for event registration, donation history, and blood requests. Existing Patient accounts are consolidated by the update migration while their records remain available.

Uploading an ID at registration is optional. A public account holder can add or replace the saved ID from **My Profile**. A patient can also upload an ID with a blood reservation; that copy becomes the saved ID for future requests. Each reservation keeps a reference to the exact ID copy used for that request, so replacing the saved ID does not change earlier submissions. Blood Bank Staff still review the submitted documents when processing a reservation.

## Reservation Workflow

1. A patient submits a reservation and required documents.
2. QAO and the Bacolod main chapter's Blood Bank Staff receive a notification.
3. Blood Bank Staff review the requirements.
4. Staff approval creates release records, deducts matching available stock in earliest-expiry order, and marks the request `Fulfilled`. Staff can reject the request instead.
5. Approval is blocked when the selected facility lacks sufficient unexpired, unreserved stock for the requested blood type and component; no partial release is saved.

## Inventory Report Requests

1. Bacolod main chapter BBS opens **Reports** and requests either a current blood stock summary or a selected report. For a selected report, they choose Inventory, Donations, Releases, and/or Reservations, the detail level, and the report period shown above the form. The system records their account name and prevents a second pending request of the same type.
2. QAO receives an in-app notification, reviews the request and current inventory, then approves or rejects it. A rejection requires a reason. The decision and reviewer are audit logged.
3. Approval saves a fixed inventory snapshot. The requesting BBS receives a notification linked to the request and can download its PDF or protected Excel copy from **My report requests**. Other BBS accounts cannot open that request or its files.

The exported copy identifies the requester and QAO approver and includes a line for the requester's signature when printed. The worksheet lock discourages casual edits but is not tamper-proof; retain the approved report and signed PDF as the official record. Notifications use the application's existing page updates, which can take up to 15 seconds.

## Automatic Page Updates

While a page is visible, the browser checks for changes about every 15 seconds. Notification counts and recent alerts, role dashboards, inventory, blood reservations, donor screening, event schedules and registrations, and the public events map update without a manual browser refresh. Open forms and filters are left in place. This is periodic polling, so another user's change may take up to 15 seconds to appear; it does not require a separate WebSocket server. Keep the queue worker running for queued notifications.

## Event Publication Workflow

QAO-created activities are automatically approved. Public map visibility still requires a planned/ongoing event dated today or later. Facilitator-created or Facilitator-edited activities follow this workflow:

1. An Event Facilitator creates an event and proposes its map location.
2. The event remains pending and is not shown publicly.
3. QAO approves or rejects the event.
4. The Facilitator receives the decision notification.
5. An approved public event becomes visible on the map.

## Technology

- Laravel 13; use PHP 8.3 or 8.4 with the locked dependencies
- MySQL
- Blade, Vite, and Tailwind CSS
- Spatie Laravel Permission
- Laravel Notifications
- Leaflet and OpenStreetMap
- Laravel Excel and DomPDF

## Local Installation

Prerequisites: Git, Composer 2, PHP 8.3 or 8.4, MySQL, and Node.js 24 with npm. Enable PHP's PDO MySQL, PDO SQLite (tests), GD, ZIP, mbstring, fileinfo, OpenSSL, and XML extensions. Run commands from a terminal where `php`, `composer`, `node`, and `npm` are available.

**1. Clone and install dependencies** (PowerShell):

```powershell
git clone https://github.com/8qVoid/cbis-thesis.git
cd cbis-thesis
composer install
Copy-Item .env.example .env
```

**2. Start MySQL and create an empty database** using HeidiSQL, phpMyAdmin, or the MySQL console:

```sql
CREATE DATABASE centralized_blood_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Edit `.env` to match your local MySQL credentials:

```dotenv
APP_URL=http://localhost:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=centralized_blood_inventory
DB_USERNAME=root
DB_PASSWORD=
MAIL_MAILER=log
```

The log mailer lets you test without an email account. Verification links and emails are written to `storage/logs/laravel.log`; configure your own SMTP credentials for real delivery. Never commit `.env`, patient documents, or database backups.

**3. Initialize and build**:

```powershell
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
npm ci
npm run build
php artisan serve --host=localhost --port=8000
```

**4. Keep two additional terminals running** in the project directory for queued notifications and scheduled inventory checks:

```powershell
php artisan queue:work --tries=3 --timeout=90
```

```powershell
php artisan schedule:work
```

Open [http://localhost:8000](http://localhost:8000). Keep MySQL running. After restarting your PC, restart MySQL and the three Artisan commands; you do not need to reinstall or reseed. Map tiles require internet access.

For an existing local clone receiving the saved-ID feature, pull the latest code and apply its new database migration while MySQL is running:

```powershell
git pull origin main
composer install
php artisan migrate
php artisan optimize:clear
npm ci
npm run build
```

Satellite view loads Esri imagery through zoom level 18 where available. It stops there because the tile service may have no imagery at a closer zoom for a location; Street view retains its own zoom range.

Do not use `migrate:fresh` on an existing database: it deletes all tables. For an existing checkout, back up the database, run `git pull`, `composer install`, `php artisan migrate`, `php artisan db:seed --class=RolePermissionSeeder`, `php artisan optimize:clear`, `npm ci`, and `npm run build`; then restart workers. The role seeder updates permissions and converts legacy role names, so review customized accounts first. Do not regenerate an existing application key.

For Laragon-specific setup, see [`docs/local-setup.md`](docs/local-setup.md).

## Seeded Development Accounts

These credentials are for local development only:

| Role | Email | Password |
| --- | --- | --- |
| QAO | `qao@gmail.com` | `password` |
| Event Facilitator | `facilitator@gmail.com` | `password` |
| Blood Bank Staff | `bbs@gmail.com` | `password` |

The seed creates the Bacolod main chapter and these three staff accounts. Register public accounts through **Create account**. QAO can add activity branches and assign Event Facilitators; Blood Bank Staff must belong to the main chapter. Existing prototype account display names may differ from their role badge. Change default passwords before using real data or exposing the site publicly.

## Testing

```powershell
php artisan test
npm run build
```

The feature suite uses a separate in-memory SQLite database configured in `phpunit.xml`; enable PDO SQLite and clear cached configuration before running it (`php artisan config:clear`). Do not point tests at a real database. The suite covers role boundaries, unified Donor/Patient registration, reservation documents and status transitions, main-chapter scope, event approval, alerts, selected reports, donation verification, and blood releases.

## Scope Exclusions

- AI or machine-learning forecasting
- Third-party hospital or national blood-bank integration
- Payments and chat
- Mobile application
