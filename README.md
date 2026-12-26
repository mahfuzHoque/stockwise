STOCKWISE - INTELLIGENT INVENTORY AND SUPPLY CHAIN MANAGEMENT SYSTEM



DESCRIPTION

StockWise is a Laravel-based inventory and supply chain management application.



TECHNOLOGY STACK

- PHP and Laravel

- Blade, Tailwind CSS and JavaScript

- MySQL / MariaDB

- Composer and npm



REQUIREMENTS

- PHP 8.3 or later

- Composer

- MySQL or MariaDB

- Node.js and npm

- Git



INSTALLATION



1. Clone the repository:

   git clone https://github.com/mahfuzHoque/stockwise.git

   cd stockwise



2. Install dependencies:

   composer install

   npm install



3. Create a MySQL database named stockwise.



4. Copy .env.example to .env and configure:

   DB_CONNECTION=mysql

   DB_HOST=127.0.0.1

   DB_PORT=3306

   DB_DATABASE=stockwise

   DB_USERNAME=root

   DB_PASSWORD=



5. Generate application key:

   php artisan key:generate



6. Run migrations:

   php artisan migrate



7. Build frontend:

   npm run build



8. Start the server:

   php artisan serve



Open http://127.0.0.1:8000 and register an account.



IMPLEMENTED FEATURES



FEATURE 01 - PRODUCT AND SKU MANAGEMENT

- Create products with unique SKUs.

- Manage product names, descriptions and categories.

- Configure unit costs and minimum stock levels.

- Search and filter products.

- Edit products.

- Activate and deactivate products.

- Prevent deactivation when stock exists.



WAREHOUSE MANAGEMENT

- Create warehouses.

- View warehouse stock balances.

- Record opening stock.

- Track on-hand, reserved, allocated and available quantities.



FEATURE 13 - WAREHOUSE STOCK TRANSFER

- Create transfers between warehouses.

- Add multiple products to transfers.

- Save draft transfers.

- Validate available stock before dispatch.

- Dispatch stock from source warehouses.

- Record outbound stock ledger entries.

- Receive full or partial transfers.

- Record received and accepted quantities.

- Update destination inventory.

- Record inbound stock ledger entries.

- Track transfer statuses.

- Cancel draft transfers.



TESTING

Run:

php artisan test



NOTES

- Keep database credentials in .env.

- Never commit private credentials.

- Ensure MySQL or MariaDB is running.

- Run migrations when new migrations are added.


