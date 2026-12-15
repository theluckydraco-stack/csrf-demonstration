#!/bin/sh
# Runs only the PHP runtime included in this extracted project.
cd -- "$(dirname -- "$0")" || exit 1
ROOT=$(pwd -P)
if [ "$(uname -s)" != "Darwin" ]; then
    echo "Use this launcher on Darwin. See START-HERE.txt."
    exit 1
fi
case "$(uname -m)" in
    arm64|aarch64) CPU=arm64 ;;
    x86_64|amd64) CPU=x64 ;;
    *) echo "Unsupported processor: $(uname -m)"; exit 1 ;;
esac
PHP="$ROOT/runtime/darwin-$CPU/php"
if [ ! -f "$PHP" ] || [ ! -f "$ROOT/launch.php" ]; then
    echo "Extract the complete portable ZIP before starting. See START-HERE.txt."
    exit 1
fi
chmod u+x "$PHP" || exit 1
PHP_INI_SCAN_DIR="$ROOT/runtime/no-extra-ini"
export PHP_INI_SCAN_DIR
"$PHP" -c "$ROOT/runtime/php.ini" "$ROOT/launch.php" "$@"
RESULT=$?
if [ "$RESULT" -ne 0 ]; then
    echo "Start failed. See START-HERE.txt. Press Enter to close."
    read -r REPLY
fi
exit "$RESULT"
