# Local development only (fase WP 1): WP-CLI with pdo_mysql, for `wp lavolta …`.
FROM wordpress:cli-php8.2
USER root
RUN docker-php-ext-install pdo_mysql
USER www-data
