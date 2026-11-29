# RiceLink

RiceLink is a PHP and MySQL/MariaDB marketplace for rice and paddy. It provides a storefront for customers, a portal for farmers, and administration tools for managing products and orders.

## Features

- Browse rice varieties, view product details, and manage a wishlist.
- Place and manage customer orders.
- Submit paddy sales through the farmer portal.
- Manage varieties, pricing, stock, and product photos through the admin area.
- Upload product photos in JPG, PNG, or WebP format (up to 5 MB).

## Requirements

- XAMPP or another Apache, PHP, and MySQL/MariaDB environment.
- PHP with the `mysqli` extension enabled.
- A database account with permission to create the configured database and tables.

## Run locally with XAMPP

1. Place the project folder under `C:\xampp\htdocs`.
2. Set the database environment variables in PowerShell. Change `root` if your MySQL account uses a different username:

   ```powershell
   setx RICELINK_DB_HOST "localhost"
   setx RICELINK_DB_USER "root"
   setx RICELINK_DB_NAME "ricelink1"
   ```

   `RICELINK_DB_PASS` is optional and defaults to an empty password. Define it in your Windows environment settings only if your database account requires one. Do not put database credentials in PHP files or commit them to source control.

3. Close and reopen the XAMPP Control Panel so Apache receives the updated environment variables, then start Apache and MySQL.
4. Open the project in a browser. For this workspace's current folder layout, use `http://localhost/RiceLink/RiceLink/`. If you placed the project directly at `C:\xampp\htdocs\RiceLink`, use `http://localhost/RiceLink/`.

On its first request, the application creates the configured database and applies the required schema migrations. The database account must have permission to create databases. The included `ricelink1.sql` file can also be imported into a new database using phpMyAdmin.

## First administrator account

Open `setup_admin.php` from the project URL to create the first administrator. Use a password of at least eight characters. The setup page locks after an administrator account has been created.

## Project layout

- `admin/` — administration pages
- `assets/` — styles, scripts, and product photos
- `auth/` — account and authentication pages
- `config/` — database connection and schema migrations
- `customer/` — customer account features
- `farmer/` — farmer portal
- `includes/` — shared page components
- `ricelink1.sql` — database schema and initial variety data

Photo sources and license details are recorded in [`assets/rice_images/credits.txt`](assets/rice_images/credits.txt).
