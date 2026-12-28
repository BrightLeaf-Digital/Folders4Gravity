#!/usr/bin/env bash
set -euo pipefail

# Run the integration suite against real WordPress, Gravity Forms and GravityView
# with its own database.
#
# WordPress core and those plugins are read from the installation this plugin sits in, but
# nothing in that installation is written to or shared: the database is a throwaway MariaDB
# container, and wp-content is a temporary directory, so the site's uploads, mu-plugins and
# object-cache.php stay out of the run.
#
#   composer test:integration
#   composer test:integration -- --filter Views
#
# Environment (all optional):
#   F4GT_TEST_WP_DIR    WordPress root. Default: the installation around this plugin.
#   F4GT_TEST_GF_DIR    Gravity Forms. Default: wp-content/plugins/gravityforms in that root.
#   F4GT_TEST_GV_DIR    GravityView. Default: wp-content/plugins/gravityview in that root.
#   F4GT_TEST_DB_HOST   Use this server instead of a container. EVERY wptests_ table in
#                       F4GT_TEST_DB_NAME (default f4gt_tests) is dropped. Also reads
#                       F4GT_TEST_DB_USER and F4GT_TEST_DB_PASSWORD.
#   F4GT_TEST_DB_IMAGE  Container image. Default: mariadb:11.

plugin_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
export F4GT_TEST_WP_DIR="${F4GT_TEST_WP_DIR:-$(cd "$plugin_dir/../../.." && pwd)}"
export F4GT_TEST_GF_DIR="${F4GT_TEST_GF_DIR:-$F4GT_TEST_WP_DIR/wp-content/plugins/gravityforms}"
export F4GT_TEST_GV_DIR="${F4GT_TEST_GV_DIR:-$F4GT_TEST_WP_DIR/wp-content/plugins/gravityview}"

for required in "$F4GT_TEST_WP_DIR/wp-settings.php" "$F4GT_TEST_GF_DIR/gravityforms.php" \
  "$F4GT_TEST_GV_DIR/gravityview.php" "$plugin_dir/vendor/bin/phpunit"; do
  if [ ! -f "$required" ]; then
    echo "Missing $required. Run composer install, and see the environment variables in $0." >&2
    exit 2
  fi
done

container=""
F4GT_TEST_CONTENT_DIR="$(mktemp -d "${TMPDIR:-/tmp}/f4gt-integration.XXXXXX")"
export F4GT_TEST_CONTENT_DIR
cleanup() {
  [ -z "$container" ] || docker rm -f -v "$container" >/dev/null 2>&1 || true
  # The plugins inside are symlinks; rm removes the links, never what they point to.
  rm -rf "$F4GT_TEST_CONTENT_DIR"
}
trap cleanup EXIT

mkdir -p "$F4GT_TEST_CONTENT_DIR/plugins" "$F4GT_TEST_CONTENT_DIR/themes" "$F4GT_TEST_CONTENT_DIR/uploads"
ln -s "$plugin_dir" "$F4GT_TEST_CONTENT_DIR/plugins/folders-4-gravity"
ln -s "$F4GT_TEST_GF_DIR" "$F4GT_TEST_CONTENT_DIR/plugins/gravityforms"
ln -s "$F4GT_TEST_GV_DIR" "$F4GT_TEST_CONTENT_DIR/plugins/gravityview"

if [ -z "${F4GT_TEST_DB_HOST:-}" ]; then
  # No password: the port is published on loopback only and the container lives for one run.
  container="f4gt-integration-$$"
  docker run -d --rm --memory 4g --memory-swap 4g --name "$container" -p 127.0.0.1::3306 --tmpfs /var/lib/mysql \
    -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_DATABASE=f4gt_tests \
    "${F4GT_TEST_DB_IMAGE:-mariadb:11}" >/dev/null
  F4GT_TEST_DB_HOST="$(docker port "$container" 3306/tcp | head -1)"
  export F4GT_TEST_DB_HOST F4GT_TEST_DB_USER=root F4GT_TEST_DB_PASSWORD="" F4GT_TEST_DB_NAME=f4gt_tests
  # The image starts a temporary server first, on its socket only; wait for the TCP one.
  ready=false
  for _ in $(seq 1 60); do
    if docker exec "$container" mariadb -h127.0.0.1 -uroot -e 'SELECT 1' f4gt_tests >/dev/null 2>&1; then
      ready=true
      break
    fi
    sleep 1
  done
  if [ "$ready" = false ]; then
    echo "The test database did not start:" >&2
    docker logs "$container" 2>&1 | tail -20 >&2
    exit 2
  fi
fi

# A run that hangs or keeps growing is stopped, instead of taking the machine down with it.
# WordPress lifts PHP's own memory limit while it loads, so the process gets one as well: 4 GB.
ulimit -v 4000000
php=(timeout --verbose --foreground --kill-after=10 600 php -d memory_limit=1G)
cd "$plugin_dir"
status=0
export WP_PHPUNIT__TESTS_CONFIG="$plugin_dir/tests/integration/wp-tests-config.php"
"${php[@]}" vendor/bin/phpunit -c phpunit-integration.xml "$@" || status=1

# The tests that need a network of sites, unless this run was asked for only some of the tests.
if [ "$#" -eq 0 ]; then
  WP_MULTISITE=1 "${php[@]}" vendor/bin/phpunit -c phpunit-integration.xml --group ms-required || status=1
fi
exit "$status"
