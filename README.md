# CFPA Adrar – تسيير النفقات

PHP/MySQL app for managing trainee lists, payment vouchers and payment mandates.

## التشغيل / Setup

1. Install PHP 8.1+ (extensions: pdo_mysql, mbstring, xml, zip, gd) and MySQL/MariaDB (e.g. XAMPP).
2. Install dependencies: `composer install`
3. Create the database: `mysql -u root < sql/schema.sql`
   (optional test data: `mysql -u root < sql/sample_data.sql`)
4. Copy `config.local.php.example` to `config.local.php` and set the DB credentials.
   Recommended: create a dedicated DB user with `sql/create_app_user.sql` instead of using root.
5. Run: `php -S localhost:8080` then open http://localhost:8080

## الأمان / Security

- **First login:** with no users in the DB, open the app from the same machine (localhost) and create the first admin account.
  Or from the command line: `php tools/create_user.php <username>` (also resets a forgotten password).
- All pages require login. Sessions expire after 2 hours of inactivity; 5 wrong passwords lock the account for 15 minutes.
- All forms (including delete buttons) are protected with CSRF tokens.
- Error details are hidden from users and written to the PHP error log. Set `'debug' => true` in `config.local.php` only while developing.
- `.htaccess` blocks direct access to `config*.php`, `sql/`, `vendor/`, `tools/` and `.git` on Apache (XAMPP/WAMP).
- Excel import accepts only `.xlsx`, `.xls`, `.xml` up to 10 MB.
