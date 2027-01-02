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
cat > bin/chown <<'SH'
#!/bin/sh
echo "$*" >> ownership.log
SH
cat > bin/php <<'SH'
#!/bin/sh
case "$2" in
  migrate:status) echo 'Migration name' ;;
  passport:keys)
    if flock -n -x 8 8< ./storage; then
      echo 'Key generation must hold the storage lock.' >&2
      exit 1
    fi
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
  local mode="$1" key
  for key in storage/oauth-private.key storage/oauth-public.key; do
    if [[ -z "$(find -L "$key" -maxdepth 0 -type f -perm "$mode")" ]]; then
      echo "Expected $key to have mode $mode after $2." >&2
      exit 1
    fi
  done
}

assert_key_owners() {
  local key
  for key in storage/oauth-private.key storage/oauth-public.key; do
    grep -F 'www-data:www-data' ownership.log | grep -F "$key" >/dev/null || {
      echo "Expected www-data to own $key after $1." >&2
      exit 1
    }
  done
}

PASSPORT_PRIVATE_KEY=private PASSPORT_PUBLIC_KEY=public bash entrypoint true >/dev/null
if PASSPORT_PRIVATE_KEY=private bash entrypoint true >startup.log 2>&1 || ! grep -q 'must be configured together' startup.log; then
  echo 'An incomplete environment pair must stop startup.' >&2
  exit 1
fi
[[ ! -e generations ]] || { echo 'Environment keys must skip key generation.' >&2; exit 1; }

bash entrypoint true >/dev/null &
first_api=$!
bash entrypoint true >/dev/null &
second_api=$!
wait "$first_api"
wait "$second_api"
[[ "$(cat generations)" == generated ]] || { echo 'Concurrent APIs must generate only one pair.' >&2; exit 1; }
assert_key_modes 0600 'first boot'
assert_key_owners 'first boot'
for directory in storage storage/app/public storage/framework/cache/data storage/logs; do
  [[ -n "$(find "$directory" -maxdepth 0 -perm 0775)" ]] || { echo "Expected mode 775 on $directory." >&2; exit 1; }
done

chmod 775 storage/oauth-*.key
: > ownership.log
bash entrypoint true >/dev/null
assert_key_modes 0600 'upgrade with existing keys'
assert_key_owners 'upgrade with existing keys'

: > ownership.log
for command in queue:work schedule:work; do
  bash entrypoint php artisan "$command" >/dev/null
  assert_key_modes 0600 "$command"
done

chmod 640 storage/oauth-*.key
PASSPORT_PRIVATE_KEY=private PASSPORT_PUBLIC_KEY=public bash entrypoint true >/dev/null
assert_key_modes 0640 'environment override'

mkdir managed
for key in oauth-private.key oauth-public.key; do
  mv "storage/$key" "managed/$key"
  ln -s "../managed/$key" "storage/$key"
done
bash entrypoint true >/dev/null
assert_key_modes 0640 'reuse of externally managed keys'
if grep -q 'oauth-.*\.key' ownership.log; then
  echo 'Only the API should change ownership of its own local keys.' >&2
  exit 1
fi

rm managed/oauth-private.key managed/oauth-public.key
if bash entrypoint true >startup.log 2>&1 || ! grep -q 'Incomplete Passport key pair' startup.log; then
  echo 'Broken key links must stop startup before generation.' >&2
  exit 1
fi

rm storage/oauth-private.key storage/oauth-public.key
echo private > storage/oauth-private.key
if bash entrypoint true >startup.log 2>&1 || ! grep -q 'Incomplete Passport key pair' startup.log; then
  echo 'An incomplete local pair must stop startup before generation.' >&2
  exit 1
fi

[[ "$(cat generations)" == generated ]] || { echo 'Passport keys were regenerated.' >&2; exit 1; }
echo 'Docker Passport key permissions tests passed.'
