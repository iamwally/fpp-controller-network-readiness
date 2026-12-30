#!/usr/bin/env python3
"""Controller Network Readiness - verbose, with run type marking"""
import asyncio, json, logging, os, subprocess, sys, time

try:
    from wyze_sdk import Client
except ImportError:
    Client = None
try:
    from kasa import Discover
except ImportError:
    Discover = None
try:
    from tplinkcloud import TPLinkDeviceManager
except ImportError:
    TPLinkDeviceManager = None

CONFIG = "/home/fpp/media/config/plugin.fpp-controller-network-readiness"
LOG = "/home/fpp/media/logs/controller_network_readiness.log"
os.makedirs(os.path.dirname(LOG), exist_ok=True)

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(levelname)s %(message)s",
    handlers=[
        logging.FileHandler(LOG),
        logging.StreamHandler(sys.stdout)
    ]
)
log = logging.getLogger("net-ready")

def load_config():
    if not os.path.exists(CONFIG):
        return None
    with open(CONFIG) as f:
        return json.load(f)

def ping(ip):
    try:
        r = subprocess.run(["ping", "-c", "2", "-W", "2", ip], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=6)
        return r.returncode == 0
    except Exception:
        return False

def get_wyze(creds):
    if not Client:
        raise RuntimeError("wyze-sdk missing")
    email = creds.get("email", "").strip()
    password = creds.get("password", "").strip()
    key_id = creds.get("key_id", "").strip()
    api_key = creds.get("api_key", "").strip()
    resp = Client().login(email=email, password=password, key_id=key_id, api_key=api_key)
    return Client(token=resp["access_token"])

def discover_and_log_plugs(client):
    log.info("=== Wyze plugs discovered ===")
    plugs = client.plugs.list()
    for p in plugs:
        nickname = getattr(p, "nickname", None) or getattr(p, "name", "?")
        mac = getattr(p, "mac", "?")
        model = getattr(getattr(p, "product", None), "model", "?")
        online = getattr(p, "is_online", True)
        log.info(f"  '{nickname}'  MAC={mac}  model={model}  online={online}")
    return plugs

def power_cycle_wyze(client, plug, off_secs):
    try:
        nickname = getattr(plug, "nickname", "unknown")
        mac = getattr(plug, "mac", "?")
        model = getattr(getattr(plug, "product", None), "model", "?")
        log.info(f"Power cycling Wyze '{nickname}' ({mac})")
        client.plugs.turn_off(device_mac=mac, device_model=model)
        time.sleep(off_secs)
        client.plugs.turn_on(device_mac=mac, device_model=model)
        log.info(f"  Power cycle complete for {nickname}")
        return True
    except Exception as e:
        log.error(f"Wyze power cycle failed: {e}")
        return False

def list_plugs_json():
    cfg = load_config() or {}
    names = []
    w = cfg.get("credentials", {}).get("wyze", {})
    if w.get("email") and Client:
        try:
            c = get_wyze(w)
            for p in c.plugs.list():
                n = getattr(p, "nickname", None) or getattr(p, "name", "")
                if n:
                    names.append(n)
        except Exception as e:
            print(f"ERROR (Wyze): {e}")
    k = cfg.get("credentials", {}).get("kasa", {})
    if k.get("email") and TPLinkDeviceManager:
        try:
            mgr = TPLinkDeviceManager(k["email"], k["password"])
            for d in asyncio.run(mgr.get_devices()):
                n = getattr(d, "alias", None)
                if n:
                    names.append(n)
        except Exception as e:
            print(f"ERROR (Kasa): {e}")
    print(json.dumps(sorted(set(names))))

def main():
    run_type = "MANUAL" if (len(sys.argv) > 1 and sys.argv[1] == "--manual") else "SCRIPT"
    log.info(f"===== Controller Network Readiness starting ({run_type}) =====")

    cfg = load_config()
    if not cfg:
        log.error("No config found")
        return
    controllers = {}
    for line in cfg.get("mappings", "").strip().splitlines():
        if "=" in line:
            ip, name = line.split("=", 1)
            controllers[ip.strip()] = name.strip()
            log.info(f"Mapped {ip.strip()} -> plug '{name.strip()}'")
    if not controllers:
        log.warning("No mappings configured")
        return
    off = int(cfg.get("off_secs", 15))
    wait = int(cfg.get("boot_wait", 120))
    maxa = int(cfg.get("max_attempts", 8))
    still = set(controllers.keys())

    wyze_client = None
    wcreds = cfg.get("credentials", {}).get("wyze", {})
    if wcreds.get("email") and Client:
        try:
            wyze_client = get_wyze(wcreds)
            log.info("Wyze login successful")
            if wyze_client:
                discover_and_log_plugs(wyze_client)
        except Exception as e:
            log.error(f"Wyze login failed: {e}")

    for att in range(1, maxa + 1):
        log.info(f"--- Attempt {att}/{maxa} ---")
        down = set()
        for ip in list(still):
            if ping(ip):
                log.info(f"{ip} is UP")
            else:
                log.warning(f"{ip} is DOWN")
                down.add(ip)
                plug_name = controllers[ip]
                if wyze_client:
                    try:
                        for p in wyze_client.plugs.list():
                            n = getattr(p, "nickname", None) or getattr(p, "name", "")
                            if n and n.lower() == plug_name.lower():
                                power_cycle_wyze(wyze_client, p, off)
                                break
                    except Exception as e:
                        log.error(f"Wyze cycle error: {e}")
        still = down
        if not still:
            break
        if att < maxa:
            log.info(f"Waiting {wait}s for controllers to boot...")
            time.sleep(wait)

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
    log.info(f"===== Run finished ({run_type}) =====")

if __name__ == "__main__":
    if len(sys.argv) > 1 and sys.argv[1] == "--list":
        list_plugs_json()
    else:
        main()
