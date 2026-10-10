# VendorSync MySQL schema

vendorsync.sql creates the 16 tables needed by the application. It contains no sample business data or default users.

Your database has already been imported and the Laravel app is configured to use vendorsync. Do not import the SQL again. Create your account through /register, then add your own suppliers and products.

For another fresh installation, either import vendorsync.sql once or use Laravel migrations against an empty database. The inventory migration detects the SQL-imported tables and registers them without recreating or clearing them.

Local .env settings:

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=vendorsync
DB_USERNAME=root
DB_PASSWORD=
SESSION_DRIVER=file
CACHE_STORE=file

Use your real local MySQL credentials; a blank password applies only to a local account configured that way. Run php artisan config:clear after changing .env.

Products link to suppliers through product_supplier. Every product normally has one stocks record. Orders contain supplier_order_items. Receiving an order and stock adjustments are handled transactionally by the application and recorded in stock_movements. Foreign keys restrict deletion of records with history.

The SQL import includes database CHECK constraints. Laravel migrations also recreate the schema for fresh installations; the application validates quantities, amounts and order transitions in either setup. Prices are MYR and stored as decimals. Timestamps are stored in UTC and displayed in Malaysia time.

See the main README for workflows and test commands. Do not use destructive migration reset commands on your working database.
