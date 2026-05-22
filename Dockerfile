FROM php:8.2-apache

# Install SQLite3 extension
RUN apt-get update && apt-get install -y sqlite3 libsqlite3-dev
RUN docker-php-ext-install pdo_sqlite

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy all files
COPY . /var/www/html/

# Set permissions
RUN chmod -R 777 /var/www/html

EXPOSE 80