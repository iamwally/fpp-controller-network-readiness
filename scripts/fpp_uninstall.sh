#!/bin/bash
# FPP Plugin Uninstall Script

PLUGIN_DIR=$(cd "$(dirname "$0")/.." && pwd)
WRAPPER="/home/fpp/media/scripts/controller_network_readiness.sh"

rm -rf "$PLUGIN_DIR/venv"
rm -f "$WRAPPER"

echo "Uninstall complete."
