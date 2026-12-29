---
name: php-pruebas-lerd
description: "El `php` del PATH es el wrapper de lerd y puede fallar; usar /usr/bin/php para artisan test y pint"
metadata:
  node_type: memory
  type: reference
  originSessionId: d2c27916-ecbe-4415-9872-ab6e8cc1c10e
  modified: 2026-11-04T14:36:43.285Z
---

`php` en el PATH es `~/.local/share/lerd/bin/php` (contenedor podman). El 2026-11-04 fallaba porque lerd tenía registrada la ruta `/run/media/kmoreno/57D9-29451/...` (el disco se montó como `57D9-2945`). `/usr/bin/php` (8.5, con pdo_sqlite) funciona: `/usr/bin/php artisan test` y `/usr/bin/php vendor/bin/pint`.
