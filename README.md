# VendorSync

Laravel 12 inventory and supplier management for a single store, using MySQL. All registered team accounts share the same store data and permissions.

## Open the application

Start MySQL in XAMPP, run `php artisan serve`, and open http://127.0.0.1:8000. Create an account at /register, then sign in. There are no default credentials or sample records.

The existing local .env is configured for the imported vendorsync database. Keep your actual database credentials in .env, never in source control. After changing them run `php artisan config:clear`.

## First use

1. Add a supplier under Suppliers.
2. Add a product with its SKU, category, selling price and at least one supplier. Then use Stock → Add stock to create its stock record.
3. On the product detail page, set unit cost, minimum order quantity and lead time for its selected suppliers.
4. Open Stock → Add stock, select the product, and enter initial quantity, reorder level, target stock and location. Use Edit to update the record; quantity changes require a reason.
5. A manager adds each supplier together with its login email and password, and gives those to the supplier. Suppliers without a login are marked "Needs login" and cannot receive orders.
6. Staff create an order (products and quantities). Prices come from each product's price, set by a manager, and cannot be changed on the order. The supplier signs in and accepts the order, or declines it with a reason. Staff can cancel with a reason. When the goods arrive, staff mark the order Delivered, which adds the quantities to stock once.

## Roles

- **Manager**: everything, including products and their prices, suppliers and their logins, and deleting stock records. Existing accounts and the first registered account are managers.
- **Staff**: dashboard, stock counts and adjustments, creating and cancelling orders, recording deliveries. Public registration creates staff accounts.
- **Supplier**: signs in to the supplier portal, sees only its own orders and accepts or declines them (with a reason).

Order statuses: Awaiting supplier → Accepted · awaiting delivery → Delivered, or Cancelled (with the reason and who cancelled or declined).

## Modules

- Authentication: registration, sign-in with throttling, remember me, sign-out and protected routes.
- Dashboard: real product/supplier counts, low-stock alerts, open orders and recent stock movements.
- Products: create, search, view, edit, delete unused products, archive products as inactive, and maintain supplier terms.
- Stock: database quantities, status filters, SKU search, reorder thresholds, storage locations and an audit history with user attribution.
- Suppliers: contact details, product relationships, order history and active/inactive status.
- Orders: drafts, editing, marking as ordered, partial/full receiving, cancellation and deletion of unreceived drafts/cancelled orders.

Stock status is Out of Stock at zero, Low Stock when positive and at or below the reorder level, and In Stock above that level. Progress bars show quantity divided by target stock, capped at 100%.

Inventory adjustments use an expected previous quantity to reject stale forms. Receipts lock rows and run in a transaction, validate remaining quantities, and reject repeated/stale submissions. Financial amounts use decimal database columns; order totals are calculated from their items in MYR. Creating an order records it as Pending; it does not contact the supplier. The interface shows Pending, Delivered and Cancelled. Existing database statuses remain compatible; partially received legacy orders add only their remaining units when marked Delivered.

Referenced products and suppliers are protected from deletion to preserve history. Mark them inactive instead. Quantity corrections are recorded as new adjustments. Deleting a stock record permanently removes its balance and movement history; its product and supplier orders remain.

## Database setup

The supplied database/sql/vendorsync.sql is for an empty database only. If you have already imported it, do not import it again. Run `php artisan migrate` to register any new migrations. The inventory migration detects existing tables and preserves their records.

For a fresh installation, install Composer dependencies, copy .env.example to .env, configure MySQL, run `php artisan key:generate` and `php artisan migrate`. Do not run migrate:fresh or migrate:refresh against a database containing records you want to keep.

The application serves its CSS and JavaScript directly from public; no Node build is required. Passwords are hashed by Laravel. Forms use CSRF protection and server-side validation. This is a shared-store application, not separate inventory per account. Public registration should be restricted before exposing a private business installation to the internet.

## Verification

Create a dedicated empty MySQL database once with `CREATE DATABASE vendorsync_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`, then run `composer test` for the automated suite. phpunit.xml selects `vendorsync_testing` using the MySQL server credentials from .env. Tests rebuild this disposable database; never store business data there. The test bootstrap refuses to run against any other database. Coverage includes authentication, CRUD, view rendering, search and filters, stock history, stale updates, supplier minimums, receiving limits, duplicate receipts and transaction rollback.

Run `php tests/Support/mysql-smoke.php` for an additional check against the configured local vendorsync MySQL database. It creates temporary test records inside a transaction and rolls them all back. It never runs migrations and verifies row counts afterwards. Auto-increment sequences may advance.

Validated in this workspace: 17 automated tests / 204 assertions; MySQL stock adjustment and partial/full receiving; duplicate rejection and rollback; Blade compilation; live login page HTTP 200. Browser visual review was unavailable.

Low-stock rows include a Restock action that preselects the product and an active linked supplier, with the target-stock shortfall (or minimum order quantity, whichever is greater). Review the draft before submitting. Existing products without a supplier can be fixed using Edit product; no supplier is assigned automatically to old records.

## Stock Management CRUD

Create: Stock → Add stock. Only products not already tracked are offered. Existing stock is preserved.
Read: Stock → View; search by name/SKU and filter by status.
Update: Stock → Edit; change quantities, reorder/target levels and location. Quantity changes require a reason and are recorded in movement history.
Delete: Open a stock record → Delete record. Any stock record can be deleted after confirmation, including nonzero balances. Its movement history is deleted with it; product and order records remain.
