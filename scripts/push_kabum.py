#!/usr/bin/env python3
"""Read KaBuM from this computer and send the prices to the site.

KaBuM refuses the hosted server but answers other networks. This reads the same
pages the server would, under the same name, and posts them to the signed
ingest endpoint (docs/discovery.md).

    python scripts/push_kabum.py --check    read KaBuM only, send nothing
    python scripts/push_kabum.py            read and send, once
    python scripts/push_kabum.py --every 30 repeat every 30 minutes

Needs DISCOVERY_WEBHOOK_SECRET, the same value the server has, in the
environment or in envs/.env.render.
"""

import argparse
import hashlib
import hmac
import json
import os
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

SITE = "https://priceticker.onrender.com"
API = "https://servicespub.prod.api.aws.grupokabum.com.br/catalog/v2/products-by-category/hardware/"
AGENT = "PriceTicker/1.1"
# Source id: listing path and pages of 100, as in config/discovery-hardware.php.
CATEGORIES = {
    "kabum-gpu": ("placa-de-video-vga", 5),
    "kabum-processor": ("processadores", 6),
    "kabum-motherboard": ("placas-mae", 7),
    "kabum-ram": ("memoria-ram", 9),
    "kabum-ssd": ("ssd-2-5", 8),
    "kabum-hdd": ("disco-rigido-hd", 6),
    "kabum-psu": ("fontes", 7),
}


def secret() -> str:
    value = os.environ.get("DISCOVERY_WEBHOOK_SECRET", "")
    env_file = Path(__file__).resolve().parent.parent / "envs" / ".env.render"
    if not value and env_file.is_file():
        for line in env_file.read_text(encoding="utf-8").splitlines():
            name, _, rest = line.partition("=")
            if name.strip() == "DISCOVERY_WEBHOOK_SECRET":
                value = rest.strip().strip("\"'")
    return value


def fetch(path: str, page: int) -> list:
    url = f"{API}{path}?page_number={page}&page_size=100&sort=most_searched"
    request = urllib.request.Request(url, headers={"User-Agent": AGENT, "Accept": "application/json"})
    with urllib.request.urlopen(request, timeout=30) as response:
        return json.load(response).get("data") or []


def send(source: str, products: list, key: str) -> str:
    body = json.dumps({"observed_at": datetime.now(timezone.utc).isoformat(), "data": products}).encode()
    stamp = str(int(time.time()))
    signature = hmac.new(key.encode(), f"{stamp}.{source}.".encode() + body, hashlib.sha256).hexdigest()
    request = urllib.request.Request(
        f"{SITE}/api/v1/discovery/{source}/events",
        data=body,
        headers={
            "User-Agent": AGENT,
            "Content-Type": "application/json",
            "Accept": "application/json",
            "X-Discovery-Timestamp": stamp,
            "X-Discovery-Signature": signature,
        },
    )
    # A sleeping server can take more than a minute to answer.
    with urllib.request.urlopen(request, timeout=180) as response:
        return response.read().decode()


def run(key: str) -> bool:
    ok = True
    for source, (path, pages) in CATEGORIES.items():
        total = 0
        try:
            for page in range(1, pages + 1):
                products = fetch(path, page)
                if not products:
                    break
                if key:
                    send(source, products, key)
                total += len(products)
                time.sleep(2)  # One polite reader, not a burst.
        except (urllib.error.URLError, TimeoutError, ValueError) as error:
            print(f"{source}: stopped after {total} products: {error}")
            ok = False
            continue
        print(f"{source}: {total} products {'sent' if key else 'read'}")
    return ok


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--check", action="store_true", help="read KaBuM only")
    parser.add_argument("--every", type=int, metavar="MINUTES", help="repeat until stopped")
    args = parser.parse_args()
    key = "" if args.check else secret()
    if not key and not args.check:
        print("DISCOVERY_WEBHOOK_SECRET is not set. See docs/discovery.md.", file=sys.stderr)
        return 2
    while True:
        ok = run(key)
        if not args.every:
            return 0 if ok else 1
        time.sleep(max(15, args.every) * 60)


if __name__ == "__main__":
    sys.exit(main())
