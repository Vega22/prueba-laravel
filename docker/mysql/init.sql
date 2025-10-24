-- Configuración inicial de la base de datos
CREATE DATABASE IF NOT EXISTS laravel_payments CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE laravel_payments;

-- Grant privileges
GRANT ALL PRIVILEGES ON laravel_payments.* TO 'laravel'@'%';
FLUSH PRIVILEGES;