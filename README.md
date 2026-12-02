# CFPA Adrar – تسيير النفقات

PHP/MySQL app for managing trainee lists, payment vouchers and payment mandates.

## التشغيل / Setup

1. Install PHP 8.1+ (extensions: pdo_mysql, mbstring, xml, zip, gd) and MySQL/MariaDB (e.g. XAMPP).
2. Install dependencies: `composer install`
3. Create the database: `mysql -u root < sql/schema.sql`
   (optional test data: `mysql -u root < sql/sample_data.sql`)
4. Adjust DB credentials in `config.php` if needed.
5. Run: `php -S localhost:8080` then open http://localhost:8080
