# USPS Label Generator

A four-hour take-home prototype for creating, storing, and reprinting USPS shipping labels through EasyPost. Built with Laravel 13, React with Inertia, MySQL, and Pest.

The core flow is implemented and verified with one real EasyPost **test-mode** shipment and label. The label was stored as a one-page private PDF. No production postage was purchased.

## User flow

1. Register or sign in with an email address and password.
2. Enter a US sender address, US destination address, and package weight and dimensions.
3. Select **Generate test label**. The Laravel backend creates an EasyPost shipment, chooses the lowest-priced available USPS rate in USD, and buys that rate only when EasyPost reports `mode: test`.
4. View or print the PDF immediately or retrieve it later from the signed-in user's paginated label history (10 labels per page).

All EasyPost requests stay on the backend. A generated PDF is saved on private application storage and served only after checking that the signed-in user owns the label. Another user receives a 404 for that PDF. If PDF retrieval fails after purchase, the history offers a retry without repeating the buy request.

## Quick start

Requirements: PHP 8.3+, Composer, Node.js and npm, and MySQL. An **EasyPost test API key** is needed to generate labels. Redis is optional; the example configuration uses MySQL for sessions and cache.

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Create the application and test databases in MySQL:

```sql
CREATE DATABASE turno_take_home CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE turno_take_home_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Set `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` for your MySQL instance. Set `EASYPOST_API_KEY` to a **test** key; never commit `.env`. The Pest configuration uses `turno_take_home_test` and inherits the MySQL connection credentials from `.env`.

```bash
php artisan migrate
php artisan serve
```

In a second terminal, run `npm run dev`, then open the local URL printed by Artisan. Register an account to access the authenticated dashboard.

To run the tests and frontend checks:

```bash
php artisan test --compact
npm run types:check
npm run check
npm run build
```

## Assumptions and scope

- “User credentials” means the application's email/password login. The EasyPost key is one server-side application credential, never a user input.
- Only domestic addresses in the 50 US states and Washington, DC are in scope. US territories and international shipments are excluded to avoid customs flows.
- Package weight is entered in ounces; dimensions are entered in inches, matching EasyPost's parcel fields.
- The user does not choose a carrier or service. The application filters EasyPost rates to USPS and selects the lowest price. If USPS returns no rate, no label is purchased.
- Labels require an EasyPost test key. The backend checks the returned shipment mode before buying; production-mode shipments are rejected. The label is void and cannot be used for mailing.
- The label history shows only purchased labels owned by the signed-in user. The PDF is kept privately by the application rather than relying on an EasyPost file URL for later access.
- Each form submission uses a UUID kept in the same tab's `sessionStorage` until the browser receives success. A refresh followed by the same form submission reuses it. MySQL reserves `(user_id, idempotency_key)` before calling EasyPost, so a repeated request with that key cannot start a second shipment or purchase. A completed replay returns the existing label; an in-progress or uncertain replay does not purchase again. Reusing a key with different shipment details is rejected.
- The browser generates a new key when the form details change or after it receives success. This deliberately treats a changed form as a new intention. Closing the tab, using another tab or device, or losing browser storage may also produce a new key; these cases are outside the prototype's idempotency guarantee. The database, rather than browser storage, enforces uniqueness for a key.
- A failed quote keeps its key reserved; changing the form creates a new attempt. If shipment creation times out, the attempt stays reserved because EasyPost may have created a shipment without returning its ID. A failed or uncertain buy keeps its attempt and a pending label with the EasyPost shipment ID for investigation. The app never retries either operation with the same key automatically; pending records are excluded from normal history.
- PDF downloads must use HTTPS and begin with `%PDF-`. A failed download does not erase purchase metadata.

## What I would do next

- Add a quote-and-confirm step with USPS service selection before enabling production purchases.
- Reconcile uncertain purchases by querying EasyPost, recover abandoned attempts after process failures, and expose their status to users or support staff.
- Handle EasyPost outages and API errors with clear feedback and a deliberate retry policy. Add account-wide rate limiting and appropriate handling of EasyPost HTTP 429 responses.
- If vendor independence becomes necessary, define a shipping provider interface for rates, purchases, and label retrieval; generalize stored provider identifiers and evaluate the [direct USPS Labels API](https://developers.usps.com/domesticlabelsv3) as an alternative.
- Recover the same shipping intention across tabs and devices if the product needs that guarantee.
- Add address verification, move private PDFs to durable object storage, use background jobs for provider calls, and add tracking updates and refund handling.
