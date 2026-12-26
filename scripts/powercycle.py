#!/usr/bin/env python3
"""
Controller Network Readiness
Reads config from /home/fpp/media/config/plugin.fpp-controller-network-readiness
Pings controllers and power-cycles corresponding smart plugs if offline.
Supports --list mode for the wizard to discover plug names.

Uses the exact two-step login that works in the original script.
"""

import json
import logging
import os
import subprocess
import sys
import time

try:
    from wyze_sdk import Client
    from wyze_sdk.errors import WyzeApiError
except ImportError:
    print("wyze-sdk not installed. Run the plugin install script.", file=sys.stderr)
    sys.exit(1)

CONFIG_FILE = "/home/fpp/media/config/plugin.fpp-controller-network-readiness"
LOG_FILE = "/home/fpp/media/logs/controller_network_readiness.log"

os.makedirs(os.path.dirname(LOG_FILE), exist_ok=True)
logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(levelname)s %(message)s",
    handlers=[logging.FileHandler(LOG_FILE)],
)
log = logging.getLogger("net-ready")


def load_config():
    if not os.path.exists(CONFIG_FILE):
        log.error(f"Config file not found: {CONFIG_FILE}")
        return None
    with open(CONFIG_FILE) as f:
        return json.load(f)


def ping(ip: str, count: int = 2, timeout: int = 2) -> bool:
    try:
        result = subprocess.run(
            ["ping", "-c", str(count), "-W", str(timeout), ip],
            stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL,
            timeout=timeout * count + 1,
        )
        return result.returncode == 0
    except Exception:
        return False


def get_wyze_client(creds):
    """Exact two-step login from the original working script."""
    email = creds.get("email", "").strip()
    password = creds.get("password", "").strip()
    key_id = creds.get("key_id", "").strip()
    api_key = creds.get("api_key", "").strip()

    if not email or not password:
        raise ValueError("Wyze email and password are required")

    if key_id and api_key:
        response = Client().login(email=email, password=password, key_id=key_id, api_key=api_key)
    else:
        response = Client().login(email=email, password=password)

    return Client(token=response["access_token"])


def build_plug_map(client):
    plugs = client.plugs.list()
    mapping = {}
    log.info("=== Wyze plugs discovered ===")
    for p in plugs:
        name = getattr(p, "nickname", None) or getattr(p, "name", "unknown")
        mac = getattr(p, "mac", "?")
        model = getattr(p, "product", None)
        model = getattr(model, "model", "?") if model else "?"
        online = getattr(p, "is_online", "?")
        log.info(f"  '{name}'  MAC={mac}  model={model}  online={online}")
        mapping[name.lower()] = p
    return mapping


def power_cycle(client, plug, off_seconds: int) -> bool:
    try:
        nickname = getattr(plug, "nickname", "unknown")
        mac = getattr(plug, "mac", "?")
        model = getattr(plug, "product", None)
        model = getattr(model, "model", "?") if model else "?"
        log.info(f"Power cycling {nickname} ({mac})")

        client.plugs.turn_off(device_mac=mac, device_model=model)
        time.sleep(2)
        state = client.plugs.info(device_mac=mac)
        log.info(f"  After OFF: is_on={getattr(state, 'is_on', '?')}")

        time.sleep(off_seconds)

        client.plugs.turn_on(device_mac=mac, device_model=model)
        time.sleep(2)
        state = client.plugs.info(device_mac=mac)
        log.info(f"  After ON:  is_on={getattr(state, 'is_on', '?')}")

        return True
    except WyzeApiError as e:
        log.error(f"Failed to power cycle {nickname}: {e}")
        return False


def list_plugs_json():
    """Output discovered plug names as JSON for the wizard. Prints errors to stdout for debugging."""
    config = load_config()
    if not config:
        print("[]")
        return
    wyze_creds = config.get("credentials", {}).get("wyze", {})
    if not wyze_creds.get("email"):
        print("[]")
        return
    try:
        client = get_wyze_client(wyze_creds)
        plugs = client.plugs.list()
        names = []
        for p in plugs:
            name = getattr(p, "nickname", None) or getattr(p, "name", "")
            if name:
                names.append(name)
        print(json.dumps(sorted(set(names))))
    except Exception as e:
        print(f"ERROR: {type(e).__name__}: {e}")
        log.error(f"list_plugs_json failed: {e}")


def main():
    log.info("===== Controller Network Readiness starting =====")

    config = load_config()
    if not config:
        return

    mappings_raw = config.get("mappings", "")
    controllers = {}
    for line in mappings_raw.strip().splitlines():
        line = line.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        left, name = line.split("=", 1)
        ip = left.split("|")[0].strip()
        controllers[ip] = name.strip()

    if not controllers:
        log.warning("No controller mappings configured.")
        return

    off_secs = int(config.get("off_secs", 15))
    boot_wait = int(config.get("boot_wait", 120))
    max_attempts = int(config.get("max_attempts", 8))

    wyze_creds = config.get("credentials", {}).get("wyze", {})
    if not wyze_creds.get("email"):
        log.error("Wyze credentials not configured.")
        return

    try:
        client = get_wyze_client(wyze_creds)
        log.info("Wyze login successful")
        plug_map = build_plug_map(client)
    except Exception as e:
        log.error(f"Wyze login or device list failed: {e}")
        return

    resolved = {}
    for ip, name in controllers.items():
        key = name.lower()
        if key in plug_map:
            resolved[ip] = plug_map[key]
            log.info(f"Mapped {ip} -> plug '{name}'")
        else:
            log.warning(f"Plug name '{name}' not found for {ip}")

    if not resolved:
        log.error("No plugs resolved. Check mapping names.")
        return

    still_down = set(resolved.keys())

    for attempt in range(1, max_attempts + 1):
        log.info(f"--- Attempt {attempt}/{max_attempts} ---")
        next_down = set()

        for ip in list(still_down):
            if ping(ip):
                log.info(f"{ip} is UP")
            else:
                log.warning(f"{ip} is DOWN")
                next_down.add(ip)
                power_cycle(client, resolved[ip], off_secs)

        still_down = next_down
        if not still_down:
            break

        if attempt < max_attempts:
            log.info(f"Waiting {boot_wait}s for controllers to boot...")
            time.sleep(boot_wait)

    log.info("===== Final status =====")
    all_up = True
    for ip in controllers:
        status = "UP" if ping(ip) else "DOWN"
        log.info(f"  {ip}: {status}")
        if status == "DOWN":
            all_up = False

    if all_up:
        log.info("All controllers online. Ready for show.")
    else:
        log.error("Some controllers still offline after max attempts.")


if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "--list":
        list_plugs_json()
        sys.exit(0)
    main()
