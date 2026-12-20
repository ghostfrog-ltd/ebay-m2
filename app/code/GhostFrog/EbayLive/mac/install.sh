#!/bin/sh
# Installs or updates the text helper for this Mac user, and starts it now and at each login.
# Usage: sh install.sh <iMessage address or number to text>
set -eu
[ $# -eq 1 ] && [ -n "$1" ] || { echo "Usage: sh install.sh <iMessage address or number to text>" >&2; exit 1; }

label=com.ghostfrog.ebay-live.texts
here=$(cd "$(dirname "$0")" && pwd)
dir="$HOME/Library/Application Support/ghostfrog-ebay-live"
log="$HOME/Library/Logs/ghostfrog-ebay-live-texts.log"
plist="$HOME/Library/LaunchAgents/$label.plist"

# launchd may not run files from an external drive, so the helper is copied to the home folder.
umask 077
mkdir -p "$dir"
cp "$here/texts.py" "$dir/texts.py"
/usr/bin/python3 -c 'import json, sys; print(json.dumps({"recipient": sys.argv[1]}))' "$1" > "$dir/config.json"

/usr/bin/python3 - "$plist" "$label" "$dir/texts.py" "$log" <<'PY'
import plistlib, sys
path, label, script, log = sys.argv[1:]
with open(path, 'wb') as file:
    plistlib.dump({'Label': label, 'ProgramArguments': ['/usr/bin/python3', '-u', script], 'RunAtLoad': True,
                   'KeepAlive': True, 'ThrottleInterval': 30, 'StandardOutPath': log, 'StandardErrorPath': log}, file)
PY

launchctl bootout "gui/$(id -u)/$label" 2>/dev/null || true
launchctl bootstrap "gui/$(id -u)" "$plist"
echo "Installed. It texts $1 and logs to $log"
