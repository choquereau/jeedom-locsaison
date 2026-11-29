#!/bin/bash
set -e
cd "$(dirname "$0")/.."
CONTAINER="${1:-jeedom-locsaison-test}"
TARGET=/var/www/html/plugins/locsaison
export COPYFILE_DISABLE=1
docker exec "$CONTAINER" mkdir -p "$TARGET"
tar --exclude=.git -cf - . | docker exec -i "$CONTAINER" tar -xf - -C "$TARGET"
docker exec "$CONTAINER" chown -R www-data:www-data "$TARGET"
echo "Plugin copié dans $CONTAINER:$TARGET"
