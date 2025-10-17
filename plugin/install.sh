#!/bin/bash

set -euo pipefail

THEME="jupiter"
PLUGIN_BASE="/usr/local/cpanel/base/frontend/${THEME}/redis_plugin"

# Resolve the directory that contains this script so we can copy the local plugin assets.
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"

echo "Removing previous Redis Manager plugin, if present..."
rm -rf "${PLUGIN_BASE}"
mkdir -p "${PLUGIN_BASE}"

echo "Copying local plugin files into place..."
cp -a "${SCRIPT_DIR}"/. "${PLUGIN_BASE}"

echo "Registering plugin with cPanel..."
/usr/local/cpanel/scripts/install_plugin "${PLUGIN_BASE}" --theme "${THEME}"

echo "Setting permissions..."
chmod -R 755 "${PLUGIN_BASE}"

echo "Redis Manager plugin deployment complete."