#!/usr/bin/env bash
# Kiem thu giao dien bang Chrome that tren app.kt-soft.vn; tao cua hang 'ZZTEST Reg' roi xoa sau khi xong.
set -u
export PYTHONIOENCODING=utf-8
HOST="${FTP_HOST:-103.75.184.20}"; REMOTE_DIR="${FTP_DIR:-domains/app.kt-soft.vn}"; A="${SITE_URL:-https://app.kt-soft.vn}"
[ -z "${FTP_USERPASS:-}" ] && [ -f "$HOME/.qlbh_ftp" ] && FTP_USERPASS=$(head -n1 "$HOME/.qlbh_ftp" | tr -d "$(printf '\r\n')")
: "${FTP_USERPASS:?Can FTP_USERPASS}"
cd "$(dirname "$0")/.." || exit 1
W=$(mktemp -d); KEY=$(python -c "import secrets;print(secrets.token_hex(16))")
sed "s/__KEY__/$KEY/" tools/test_probe.php > "$W/probe.php"
curl -s --ftp-create-dirs --user "$FTP_USERPASS" -T "$W/probe.php" "ftp://$HOST/$REMOTE_DIR/_chk_probe.php"
probe() { curl -s "$A/_chk_probe.php?key=$KEY&$1"; }
trap 'probe "a=cleanup" >/dev/null; curl -s --user "$FTP_USERPASS" -Q "DELE $REMOTE_DIR/_chk_probe.php" "ftp://$HOST/" >/dev/null; rm -rf "$W"' EXIT
probe "a=cleanup" >/dev/null
python tools/ui_test.py "${1:-$(cygpath -w "$W")\\shots}"
