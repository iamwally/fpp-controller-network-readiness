#!/bin/bash
# FPP Plugin Install Script
# Uses its own venv so it never touches the original /home/fpp/wyze-venv
# Also creates a wrapper script in the regular FPP scripts folder

PLUGIN_DIR=$(cd "$(dirname "$0")/.." && pwd)
VENV="$PLUGIN_DIR/venv"
WRAPPER="/home/fpp/media/scripts/controller_network_readiness.sh"

echo "Installing Controller Network Readiness plugin..."

python3 -m venv "$VENV"
"$VENV/bin/pip" install --upgrade pip
"$VENV/bin/pip" install wyze-sdk

chmod +x "$PLUGIN_DIR/scripts/powercycle.py"
chmod +x "$PLUGIN_DIR/scripts/fpp_install.sh"
chmod +x "$PLUGIN_DIR/scripts/fpp_uninstall.sh"

# Create easy-to-find wrapper in the regular scripts directory
cat > "$WRAPPER" << 'EOF'
#!/bin/bash
# Wrapper for Controller Network Readiness plugin
/home/fpp/media/plugins/fpp-controller-network-readiness/venv/bin/python3 \
  /home/fpp/media/plugins/fpp-controller-network-readiness/scripts/powercycle.py
EOF

chmod +x "$WRAPPER"

echo "Installation complete."
echo "Wrapper created at: $WRAPPER"
echo "Configure via Status/Control → Plugins → Controller Network Readiness"
