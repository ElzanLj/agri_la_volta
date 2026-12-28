#!/bin/sh
# Prepares the WordPress test site (127.0.0.1:8082) and runs the HTTP tests of the plugin. Local development only.
#   sh docker/wordpress-test/run.sh [PHPUnit arguments]
set -eu
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/../.."
mkdir -p wordpress/.dev-test-storage wordpress/.dev-test-uploads
# Marks the folder as the test one: prepare.sh and the tests refuse to delete anything in an "uploads" without it.
: > wordpress/.dev-test-uploads/.lavolta-test-uploads

docker compose --profile test up -d db wordpress-test

# The root password stays inside the database container.
docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot -e "CREATE DATABASE IF NOT EXISTS agriturismo_wp_http_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON agriturismo_wp_http_test.* TO \"$MARIADB_USER\"@\"%\";"'

plugin=/repo/wordpress/wp-content/plugins/lavolta-core
docker compose --profile test run --rm -T wptests sh "$plugin/tests/Http/prepare.sh"
docker compose --profile test run --rm -T --use-aliases wptests php /repo/vendor/bin/phpunit -c "$plugin/phpunit-http.xml" "$@"
