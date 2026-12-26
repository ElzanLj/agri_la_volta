# Local development only (fase WP 1). The official image lacks pdo_mysql, which the plugin
# lavolta-core needs for its own database connection; the hosting must offer it too.
FROM wordpress:php8.2-apache
RUN docker-php-ext-install pdo_mysql
