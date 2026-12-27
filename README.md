# Configurable Property Management PWA

An expanded multi-tenant property management workspace and installable tenant/maintainer PWA. Built with **Laravel 12**, **Blade**, **Bootstrap 5**, **PHP 8.2–8.5**, and **MySQL or PostgreSQL**.

The release implements role-specific daily workflows, operational records, communication, administration, and reporting end to end. External-provider and advanced SaaS capabilities that still require dedicated work are listed under **Scope and limitations**.

## Included workflows

- **Roles and tenancy:** Super Admin, Owner, Staff, Landlord, Tenant, and Maintainer, with organization scoping, active-account enforcement, custom staff roles, and route-level module permissions.
- **Properties and tenants:** Searchable table/folder views, complete property-detail modals, five-step property setup with media and multiple units, optional coordinates captured manually or through browser geolocation, slider visibility controls, cascading Region → District → Ward → Village selectors backed by the supplied Tanzania directory, master-data amenities/advantages, a unit register, tenant onboarding, private profile images, protected deletion, and complete tenancy history in eight functional profile tabs.
- **Public website and navigation:** A photography-led public landing page restricted to active public listings and published website content, standalone published pages, every active home section in sort order, an opt-in active-property image slider, English/Swahili switching, date-specific availability search, detailed property/unit modals, interactive OpenStreetMap property maps with straight-line distance calculation, amenities, grouped collapsible role-aware navigation modules, route-aware breadcrumbs, and a compact sign-in screen without sample-account shortcuts.
- **Public tenant applications:** Guests can register as tenants and apply for an available unit in one flow; existing tenants reuse their account and update their profile. Applications include requested lease dates, employment and emergency-contact details, and required identity/proof-of-income KYC documents. Approval reuses the registered tenant and rechecks date availability before creating the lease.
- **Leases:** Active leases, private renewal-offer links, one-time acceptance or decline, owner-editable agreement content before either party signs, separate owner/tenant typed-signature records, content locking after the first signature, completed PDFs requiring both signatures, and scheduled rent reviews applied by daily automation.
- **Finance:** Organization-aware currency symbols and formatting across dashboards, invoices, reports, agreements, PDFs, and guest payment/renewal pages; custom invoices, partial and full demo settlement, secure public pay links, PDF receipts, late fees, reminders, collections, expenses, utility-to-invoice billing, bank statement import, exact-value payment matching, and CSV exports.
- **Maintenance and inspections:** Tenant requests with photos, safety guidance, assignment, labour and cost tracking, proof-of-work, ratings, preventive-maintenance scheduling, inspection scheduling, room notes, status tracking, and resident signatures. Maintainer records include private profile photos, personal/location/experience details, comprehensive view/edit modals, encrypted national IDs, and private organization-scoped KYC documents.
- **Operations:** Role-specific dashboards, maintainer workload/performance, an operational calendar, applications, leads, documents, and in-app notifications.
- **Communication:** Direct workspace messages, contact diary and follow-ups, role-aware notices, support-ticket conversations and assignment, resident reviews with moderation, and community facilities/visitors/polls.
- **Administration and reports:** Master data, users/roles/permissions, audit activity, editable application/website names and logos, bilingual brand taglines, editable footer text/credit/internal links, messaging/payment preferences, bilingual website sections and journal articles with images/publication controls, and sixteen operational/financial report views with CSV export. Fixed platform attribution is not imposed on the public website.
- **PWA and interface:** Installable Android/iOS browser app shell with a configured-name dynamic manifest, service worker, localized offline fallback, IndexedDB repair-request queue with serialized photo replay, responsive mobile navigation, content-only workspace loading that preserves the navigation shell, whole-sidebar collapse/expand, SweetAlert confirmations and feedback, and CKEditor rich-text fields with server-side HTML purification.
- **Tenant assistant:** Answers from the tenant’s actual invoice, lease, repair, and notice data. Optional OpenAI, Anthropic, or Gemini credentials can be saved encrypted by the owner; failures fall back to local account answers.

## Requirements

- PHP **8.2, 8.3, 8.4, or 8.5** with the extensions required by Laravel 12, plus `gd` or `imagick` for image/PDF workflows
- Composer 2
- Node.js 20.19+ or 22.12+ and npm, **only when changing or rebuilding frontend assets**; precompiled assets are included
- MySQL 8+/MariaDB 10.6+ **or** PostgreSQL 14+
- HTTPS in production for service workers, installation, push notifications, and secure account links

The expanded suite was verified with PHP 8.4.23, Laravel 12.78, and Bootstrap 5.3 using an isolated SQLite test database, including a complete migration rollback/reapplication cycle. The current release passes **53 automated tests with 595 assertions**. Browser journeys verified configured application naming in pages/manifest/offline responses, slider controls/autoplay/reduced motion, private tenant photos and all eight tabs, deep links, property geolocation and complete detail modals, live destination search and map distance calculation, SweetAlert approval/cancellation and action feedback, CKEditor settings and dynamic-unit fields, content-only GET/history navigation, sidebar collapse/expand, exactly-once offline repair replay, and 390 px mobile layouts with no console or application HTTP errors. The original release was also exercised with MariaDB 11.4. Reporting uses database-independent Eloquent aggregation rather than MySQL-specific date functions. This expanded release has not been recertified on PostgreSQL; run your own MySQL/PostgreSQL staging migration and workflow checks before production deployment.

## Quick start

1. Install the PHP application dependencies:

   ```bash
   composer install
   ```

   Precompiled frontend assets are included in `public/build`. You only need Node.js when changing the frontend; in that case, run `npm install` followed by `npm run build`.

   When updating an existing deployment, always run `composer install --no-dev --optimize-autoloader` and `php artisan migrate --force` after copying the new source. If HTMLPurifier is temporarily unavailable, rich text is safely rendered as escaped plain text instead of causing a fatal error; installing the locked Composer dependencies restores full sanitized formatting. Run `php artisan optimize:clear` after deployment and restart PHP-FPM when the server caches PHP classes in OPcache. Content-only workspace navigation automatically falls back to a full-page load when a partial request fails, allowing the actual server response to be displayed.

2. Create local configuration:

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Start MySQL with Docker, or use an existing MySQL/PostgreSQL server:

   ```bash
   docker compose up -d mysql
   ```

   The included Compose service creates database `smarttenant`, user `smarttenant`, and password `change-me`. Change all development passwords before any shared or public deployment.

4. Set `DB_*` and `APP_URL` in `.env`. The defaults match the included MySQL service. For PostgreSQL, use `DB_CONNECTION=pgsql`, normally port `5432`, and your own database credentials.

5. Create tables, load the demo workspace, and link public uploads:

   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```

   The default seeder includes the supplied Tanzania location directory: 31 regions, 195 districts, 4,334 wards, and 19,854 villages (the supplied files retain their original non-consecutive fixed IDs). For an existing installation, run `php artisan migrate` followed by `php artisan db:seed --class=LocationSeeder`. Location seeders use fixed IDs and chunked upserts, so they can be rerun without deleting existing records.

   Branding, property, journal, and other website images are served through the restricted `/media/{path}` application route, so they do not depend on a storage symlink or an absolute `APP_URL`. Keep `storage/app/public`, `storage/app/private`, `storage/framework`, and `storage/logs` writable by the web server. Tracked placeholders preserve the required framework cache/session directories in source archives.

6. Start the application and queue worker in separate terminals:

   ```bash
   php artisan serve
   php artisan queue:work --sleep=3 --tries=3 --timeout=90
   ```

   Open `http://localhost:8000`.

For frontend development with hot reload, run `npm run dev` alongside the application.

## Public website, languages, and applications

- Use the language control on the website, sign-in page, application form, or workspace to switch between English and Kiswahili. Guests retain the selection in their session; authenticated users also save it to their account. Backend pages, dynamic status labels, JavaScript alerts, and standard validation/authentication messages have Swahili translations. Website sections and journal articles support optional Swahili fields with English fallback.
- Availability searches use active-lease date overlap, not only the unit’s current status. A unit occupied today can be available for a future period after its active lease ends. Only units available for the selected dates receive an application action.
- Public applicants must supply identity and proof-of-income documents (PDF/JPG/JPEG/PNG, maximum 5 MB each); proof of address is optional. KYC files are stored on Laravel’s private local disk and can only be downloaded by an authenticated manager in the same organization with leasing permission.
- National ID/passport values use Laravel’s encrypted model cast. They are not rendered in manager review pages or public property pages. Back up `APP_KEY` securely: losing it makes encrypted IDs and integration credentials unreadable.
- Owners can edit the application and resident-facing names, logo, bilingual taglines, footer text, footer credit, safe internal footer links, and organization currency under **Settings**. The configured application name also drives authentication pages, PDFs, the PWA manifest, install prompts, and the offline page. Currency choices use supported three-letter codes and update money display throughout the workspace and public links. Website banners, home sections, journal headings, pages, and complete bilingual journal articles are managed under **Website content**. Published pages receive `/pages/{slug}` links on the public website; all active home sections appear in their configured sort order. Draft pages, inactive sections, and content from other organizations remain hidden. Public slugs are resolved only within the selected live website organization, so another organization cannot take over the same slug.
- A property appears in the home-page slider only when it is active, publicly listed, explicitly enabled for the slider, belongs to a website-live organization, and has an image. Property maps use Leaflet/OpenStreetMap without a private API credential. Destination search uses Nominatim; calculated distances are straight-line estimates rather than travel routes.
- Agreement terms are editable only by the owner and only before either signature. The owner and tenant sign separately; either signature locks the content, and the completed PDF becomes available only when both signing records exist. Existing agreements created before this release require both records before the completed PDF is issued.

## Demo accounts

All seeded accounts use password **`demo1234`**:

| Role | Email |
| --- | --- |
| Owner | `owner@smarttenant.test` |
| Staff manager | `manager@smarttenant.test` |
| Tenant | `tenant@smarttenant.test` |
| Maintainer | `maintainer@smarttenant.test` |
| Landlord | `landlord@smarttenant.test` |
| Super Admin | `admin@smarttenant.test` |

Use `php artisan migrate:fresh --seed` to reset the demo workspace. This deletes application data; never run it against a production database. Remove or change all demo credentials before deployment.

## Email, push, AI, and payments

### Email

The default `MAIL_MAILER=log` writes messages to the Laravel log for safe local testing. Configure an SMTP or supported mail provider in `.env` for real password resets and collection reminders.

### Browser push

Generate a VAPID key pair:

```bash
php artisan smarttenant:vapid
```

Copy the public and private values into `.env`, set `VAPID_SUBJECT`, then restart the queue worker. The private key must never be exposed to the browser or committed to source control. Push also requires browser permission, HTTPS, and a running queue worker.

### AI assistant

The default `fallback` provider needs no API key and uses real account data. Owners can select OpenAI, Anthropic, or Gemini under **Brand & integrations** and enter their own provider key. Keys are encrypted with Laravel’s application key. Keep `APP_KEY` secret and back it up securely; losing it makes encrypted credentials unreadable.

### Payments and autopay

The Pay Now flow is explicitly labelled **demo**: it records partial/full settlement and receipts but does not charge a real card. Autopay stores a tenant preference only. Connect and verify a real payment provider, webhooks, refunds, reconciliation, and autopay mandates before accepting live funds.

## PWA installation

- **Android/Chrome or Edge:** open the site over HTTPS, then choose **Install app** from the browser menu or the app’s install dialog.
- **iPhone/iPad Safari:** open the site, tap **Share**, then **Add to Home Screen**.
- **Desktop:** use the browser’s install icon or the workspace’s **Install mobile app** action.

The offline queue applies to the repair form marked for offline use. Private HTML and account pages are intentionally not cached. Queued photos remain in the browser’s IndexedDB until replay succeeds; clearing site data removes them. Background Sync support varies by browser, especially on iOS, so reopening the app while online also replays the queue.

## Application API

Base path: `/api/v1`.

| Method | Endpoint | Authentication | Purpose |
| --- | --- | --- | --- |
| POST | `/login` | Public | Email/password login; returns a Sanctum bearer token |
| GET | `/me` | Bearer token | Current account and role |
| GET | `/dashboard` | Bearer token | Tenant/maintainer summary counts and balances |
| GET | `/invoices` | Bearer token | Authenticated tenant’s paginated invoices |
| GET | `/repairs` | Bearer token | Tenant or assigned-maintainer repair list |

Example:

```bash
curl -X POST http://localhost:8000/api/v1/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"tenant@smarttenant.test","password":"demo1234"}'

curl http://localhost:8000/api/v1/invoices \
  -H 'Authorization: Bearer YOUR_TOKEN' \
  -H 'Accept: application/json'
```

## Scheduled automation

`smarttenant:daily` creates missing monthly invoices, applies due approved rent reviews and configured late fees, expires old leads, and creates due preventive-maintenance jobs. It is scheduled for 01:15 without overlap.

Add Laravel’s scheduler to the server’s crontab:

```cron
* * * * * cd /path/to/smarttenant && php artisan schedule:run >> /dev/null 2>&1
```

Run it manually with:

```bash
php artisan smarttenant:daily
```

## Tests

Run the isolated suite with:

```bash
php artisan test
```

The default `phpunit.xml` uses in-memory SQLite and never touches the development database. You can switch it to a dedicated MySQL or PostgreSQL test database for engine-specific staging verification. The suite covers role/module access, record scoping, invoice settlement, landlord reminder ownership, facility capacity, proof-of-work, renewals, application approval, primary and expanded pages, every report and export, utility invoicing, bank reconciliation, support, messages, reviews, administration, inactive API accounts, PDF downloads, assistant answers, maintainer unassignment, and due rent-review automation. It also covers the seeded location hierarchy and repeatability, parent-filtered options, valid and invalid property hierarchy persistence, public landing-page visibility, sample-free login content, grouped staff permissions, and breadcrumbs. Current coverage includes locale persistence and representative Swahili pages from every major module, real lease-date availability, safe property details, guest tenant registration, encrypted identity data, private organization-scoped tenant/maintainer KYC downloads, maintainer profile photos and details, organization-aware workspace/public currency, empty property galleries, owner agreement editing and signature locking, two-party PDF access, application approval with requested dates, editable branding/journal content, and symlink-independent image delivery. Coverage includes configured PWA branding, slider eligibility, coordinate validation and persistence, complete property modals and public map controls, private tenant-photo authorization, eight accessible tabs, rich-text XSS filtering, operation without HTMLPurifier through a safe plain-text fallback, new Swahili interface strings, and removal of `@else` from the home property-view modal. The current round adds published-page delivery, all-active-section rendering, organization isolation, draft/disabled-website restrictions, safe rich-text output, and same-slug isolation between live organizations.

## Production checklist

- Set `APP_ENV=production`, `APP_DEBUG=false`, the final HTTPS `APP_URL`, and strong database/mail credentials.
- Run `npm run build`, `php artisan migrate --force`, `php artisan storage:link`, and `php artisan config:cache`.
- Serve the `public/` directory through Nginx/Apache or a Laravel-compatible host; do not use the generic static-site runner for this server-backed application.
- Run supervised `queue:work` processes and the scheduler. Restart workers after deployment.
- Keep applicant/maintainer KYC documents and tenant/maintainer profile photos on private storage with authenticated, organization-scoped delivery. Replace local/public uploaded-file storage with appropriately secured private or object storage where required. Tenant, applicant, maintainer, and maintenance uploads must not be committed to source control.
- Back up both the database and uploaded files, test restores, configure TLS and security headers, and review rate limits before launch.
- Conduct legal/compliance review for signatures, payment handling, resident data, screening, and communications in every target jurisdiction.

## Scope and limitations

The operational modules are implemented, but the following still require dedicated implementation or live-provider work:

- Live card/mobile-money charging, real autopay mandates, refunds, provider-signed payment webhooks, and automatic bank-feed synchronization; the included payment and bank-matching flows use explicitly recorded demo/bank references
- SMS/WhatsApp delivery, DocuSign, and jurisdiction-specific production e-signature compliance
- Fingerprint/Face ID/WebAuthn app locking; the current `app_lock_enabled` field is only a placeholder for that future flow
- A drag-and-drop visual website builder, custom domains, turn-by-turn routing, and advanced SEO management; this release provides editable bilingual branding, website sections, journal articles, footer content, public listings, and interactive property maps with straight-line distance estimates
- AI photo triage, AI document verification, and automated owner narrative summaries
- Jurisdiction-specific tax filing, owner payouts, landlord statements, deposit refund accounting, move-out settlement, parking, vendor procurement, and full double-entry accounting
- Super Admin subscriptions, packages, coupons, affiliates, firewall, backups, and landing-page administration

## Demo imagery

The bundled landing-page demonstration uses optimized copies of architectural photography sourced from [SplitShire](https://splitshire.com), [Elle Decor](https://www.elledecor.com), and [The Local Project](https://thelocalproject.com.au). These images are presentation assets only, are not depicted as actual tenant records, and should be replaced with properly licensed property photography before a commercial launch.

## Source layout

- `app/Http/Controllers` — role-aware web workflows
- `app/Models` — Eloquent entities and relationships
- `app/Services/TenantAssistant.php` — provider abstraction and local account answers
- `app/Jobs` and `app/Console/Commands` — push delivery and daily automation
- `database/migrations` and `database/seeders` — schema and realistic demo data
- `resources/views` — Blade/Bootstrap workspace and PDF templates
- `resources/js/app.js`, `resources/js/ui.js`, and `resources/js/maps.js` — PWA, assistant, push, IndexedDB outbox, shared interface controls, editors, and maps
- `public/sw.js` and the `/manifest.webmanifest` route — installable app shell with configured branding
- `routes/api.php` — Sanctum-protected application API
