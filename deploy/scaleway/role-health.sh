#!/bin/sh
set -eu
case "${APP_ROLE:-api}" in
 api) exec curl -fsS --max-time 6 http://127.0.0.1:8080/healthz ;;
 migrate) test -f /tmp/opnform-migration-ok ;;
 jobs)
  test "$(pgrep -fc '^php /app/artisan queue:work redis --queue=[^, ]+,form-view-country ')" -eq "$WORKER_COUNT" \
    && test "$(pgrep -fc '^php /app/artisan queue:work redis --queue=submissions ')" -eq "$SUBMISSION_WORKER_COUNT" \
    && php /opt/opnform/health.php
  ;;
 scheduler)
  php -r 'exit(!is_file("/tmp/opnform-scheduler-heartbeat") || time()-filemtime("/tmp/opnform-scheduler-heartbeat") > 90);'
  ;;
 *) exit 64 ;;
esac
