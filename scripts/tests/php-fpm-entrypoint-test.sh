#!/bin/bash

set -euo pipefail

REPOSITORY_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
TEST_ROOT="$(mktemp -d)"
trap 'rm -rf "$TEST_ROOT"' EXIT

cd "$TEST_ROOT"
unset PASSPORT_PRIVATE_KEY PASSPORT_PUBLIC_KEY

# Exercise the real startup paths without writing to container-only locations.
sed -e 's|/usr/share/nginx/html/|./|g' \
    -e 's|/usr/local/etc/php/conf.d/|./|g' \
    -e 's|/var/log/|./|g' "$REPOSITORY_ROOT/docker/php-fpm-entrypoint" > entrypoint
touch artisan
mkdir bin
printf '%s\n' '#!/bin/sh' 'exit 0' > bin/chown
cat > bin/php <<'SH'
#!/bin/sh
case "$2" in
  migrate:status) echo 'Migration name' ;;
  passport:keys)
    echo generated >> generations
    echo private > storage/oauth-private.key
    echo public > storage/oauth-public.key
    chmod 660 storage/oauth-public.key
    ;;
esac
SH
chmod +x bin/*
export PATH="$TEST_ROOT/bin:$PATH"

assert_key_modes() {
  local key
  for key in storage/oauth-private.key storage/oauth-public.key; do
    if [[ -z "$(find "$key" -perm 0600)" ]]; then
      echo "Expected $key to have mode 600 after $1." >&2
      exit 1
    fi
  done
}

PASSPORT_PRIVATE_KEY=private PASSPORT_PUBLIC_KEY=public bash entrypoint true >/dev/null
[[ ! -e generations ]] || { echo 'Environment keys should skip generation.' >&2; exit 1; }

bash entrypoint true >/dev/null
assert_key_modes 'first boot'
for directory in storage storage/app/public storage/framework/cache/data storage/logs; do
  [[ -n "$(find "$directory" -maxdepth 0 -perm 0775)" ]] || { echo "Expected mode 775 on $directory." >&2; exit 1; }
done

chmod 775 storage/oauth-*.key
bash entrypoint true >/dev/null
assert_key_modes 'upgrade with existing keys'

for command in queue:work schedule:work; do
  bash entrypoint php artisan "$command" >/dev/null
  assert_key_modes "$command"
done

[[ "$(cat generations)" == generated ]] || { echo 'Passport keys were regenerated.' >&2; exit 1; }
echo 'Docker Passport key permissions tests passed.'
