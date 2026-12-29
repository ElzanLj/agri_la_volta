#!/bin/sh
# Runs inside the "wptests" container: installs or resets the WordPress test site. See docker/wordpress-test/run.sh.
set -eu
here="$(cd "$(dirname "$0")" && pwd)"
. "$here/accounts.env"
cd /var/www/html

database="$(wp eval --skip-plugins --skip-themes 'echo DB_NAME;' 2>/dev/null || true)"
# Before "core install" wp eval cannot run: the environment of the container is what wp-config.php reads.
database="${database:-$WORDPRESS_DB_NAME}"
case "$database" in
    *_test) ;;
    *) echo "Refusing to run: the database must end with _test." >&2; exit 1 ;;
esac

# The photographs of the test site: only in the folder mounted for the tests (the marker is written by run.sh),
# never in the "uploads" of the development site, which shares the volume of WordPress.
if [ ! -f wp-content/uploads/.lavolta-test-uploads ]; then
    echo "Refusing to run: wp-content/uploads is not the folder of the tests." >&2
    exit 1
fi
find wp-content/uploads -mindepth 1 ! -name .lavolta-test-uploads -delete

wp core is-installed || wp core install --url=http://127.0.0.1:8082 --title="La Volta test" \
    --admin_user="$ADMIN_USER" --admin_password="$ADMIN_PASSWORD" --admin_email="$ADMIN_EMAIL" --skip-email
wp rewrite structure '/%postname%'
wp plugin is-active lavolta-core || wp plugin activate lavolta-core
wp lavolta migrate

# The public site: the theme, the 14 pages behind the fixed addresses, indexing as on a live site.
wp theme is-active lavolta || wp theme activate lavolta
wp lavolta pages install
wp eval-file "$here/reset-pages.php"
wp lavolta content convert >/dev/null
# The initial content of the mock-up would replace the test pages at the first visit of the panel: the tests ask for it.
wp option update lavolta_content_seeded 1 >/dev/null
wp option update blog_public 1
wp rewrite flush

wp user get "$ADMIN_USER" --field=ID >/dev/null 2>&1 || wp user create "$ADMIN_USER" "$ADMIN_EMAIL" --role=administrator --user_pass="$ADMIN_PASSWORD" >/dev/null
wp user update "$ADMIN_USER" --user_pass="$ADMIN_PASSWORD" --user_email="$ADMIN_EMAIL" --skip-email >/dev/null
# As on a real installation: the public name and the address of the author are not the name used to sign in.
wp user update "$ADMIN_USER" --display_name="Titolare di prova" --user_nicename=titolare-di-prova --skip-email >/dev/null
wp user get "$EDITOR_USER" --field=ID >/dev/null 2>&1 || wp user create "$EDITOR_USER" "$EDITOR_EMAIL" --role=editor --user_pass="$EDITOR_PASSWORD" >/dev/null
wp user update "$EDITOR_USER" --user_pass="$EDITOR_PASSWORD" --skip-email >/dev/null

rm -f wp-content/lavolta-storage/debug.log wp-content/lavolta-storage/logs/*.log
echo "Test site ready."
