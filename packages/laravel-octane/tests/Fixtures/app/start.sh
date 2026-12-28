#!/bin/sh
# Runs inside the container. The repository is read-only, and Laravel needs to write.
set -e
cp -r /repo/packages/laravel-octane/tests/Fixtures/app /tmp/app
cd /tmp/app
ln -s /repo/vendor vendor
# Git does not keep empty directories, so public/ is created here too.
mkdir -p public bootstrap/cache storage/logs storage/framework/cache storage/framework/sessions storage/framework/views
php artisan worker-guard:diagnose
exec php artisan octane:start --server=frankenphp --host=0.0.0.0 --port=80 --admin-port=2019 --workers="$WORKERS"
