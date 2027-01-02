#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
SCRIPTS_DIR="${SAKURAIRO_SCRIPTS_DIR:-$ROOT_DIR/attached/Sakurairo_Scripts}"
THEME_JS_DIR="$ROOT_DIR/js"

usage() {
    cat <<'EOF'
Usage: ./_helper/update_js.sh [--install] [--check]

Build the preview bundle with Node.js 24.18.0 and pnpm 12.15.0.
Set SAKURAIRO_SCRIPTS_DIR to a Sakurairo_Scripts checkout, or use
attached/Sakurairo_Scripts. Set SAKURAIRO_SCRIPTS_SHA to a full commit
SHA to explicitly test a different revision.

Options:
  --install   Install dependencies from the frozen lockfile before building
  --check     Compare dist/ with the theme's js/ without copying any files
  -h, --help  Show this help
EOF
}

INSTALL_DEPS=0
CHECK_ONLY=0
for arg in "$@"; do
    case "$arg" in
        --install) INSTALL_DEPS=1 ;;
        --check) CHECK_ONLY=1 ;;
        -h|--help) usage; exit 0 ;;
        *) echo "Unknown argument: $arg" >&2; usage >&2; exit 1 ;;
    esac
done

if [[ ! -f "$SCRIPTS_DIR/pnpm-lock.yaml" || ! -f "$SCRIPTS_DIR/webpack.prod.js" ]]; then
    echo "Set SAKURAIRO_SCRIPTS_DIR to a Sakurairo_Scripts checkout." >&2
    exit 1
fi

# Use the same default revision as the preview workflow.
expected="${SAKURAIRO_SCRIPTS_SHA:-}"
if [[ -z "$expected" ]]; then
    expected="$(awk -F"'" '/^[[:space:]]*SCRIPTS_SHA:/ { print $2 }' "$ROOT_DIR/.github/workflows/update.yml")"
fi
if [[ ! "$expected" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Expected a full Scripts SHA in update.yml or SAKURAIRO_SCRIPTS_SHA." >&2
    exit 1
fi

cd "$SCRIPTS_DIR"
actual="$(git rev-parse HEAD)"
if [[ "$actual" != "$expected" ]]; then
    echo "Expected Scripts $expected, found $actual in $SCRIPTS_DIR." >&2
    exit 1
fi

if [[ "$INSTALL_DEPS" -eq 1 ]]; then
    pnpm install --frozen-lockfile --ignore-scripts
fi
pnpm run build

for entry in app.js page.js polyfill.js; do
    if [[ ! -s "dist/$entry" ]]; then
        echo "Missing build output: dist/$entry" >&2
        exit 1
    fi
done

if [[ "$CHECK_ONLY" -eq 1 ]]; then
    diff -qr dist "$THEME_JS_DIR"
else
    mkdir -p "$THEME_JS_DIR"
    cp -R dist/. "$THEME_JS_DIR/"
fi
