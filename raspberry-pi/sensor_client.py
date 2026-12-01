#!/usr/bin/env python3
"""Send simulated readings, or use an explicitly configured hardware adapter."""
import argparse
import importlib
import json
import logging
import random
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone
import config

def read_sensor():
    if config.MODE == 'simulation':
        return round(random.uniform(18, 26), 2), round(random.uniform(40, 70), 2)
    if config.MODE != 'physical' or ':' not in config.ADAPTER:
        raise ValueError('Physical mode requires SENSOR_ADAPTER=module:function; no sensor model is assumed.')
    module, function = config.ADAPTER.split(':', 1)
    temperature, humidity = getattr(importlib.import_module(module), function)()
    return float(temperature), float(humidity)

def send_once():
    temperature, humidity = read_sensor()
    payload = {'device_id': config.DEVICE_ID, 'temperature': temperature, 'humidity': humidity,
               'recorded_at': datetime.now(timezone.utc).isoformat(),
               'source': 'simulated' if config.MODE == 'simulation' else 'physical'}
    request = urllib.request.Request(config.API_URL, data=json.dumps(payload).encode(),
        headers={'Content-Type': 'application/json', 'Accept': 'application/json', 'Authorization': 'Bearer ' + config.API_TOKEN}, method='POST')
    with urllib.request.urlopen(request, timeout=config.TIMEOUT) as response:
        logging.info('Measurement stored: HTTP %s (%s)', response.status, payload['source'])

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--once', action='store_true')
    args = parser.parse_args()
    logging.basicConfig(level=logging.INFO, format='%(asctime)s %(levelname)s %(message)s')
    if not config.API_TOKEN or config.INTERVAL < 1 or config.TIMEOUT <= 0:
        parser.error('Set SENSOR_API_TOKEN, SENSOR_INTERVAL >= 1 and SENSOR_TIMEOUT > 0.')
    while True:
        try:
            send_once()
        except (OSError, ValueError, ImportError, AttributeError, urllib.error.URLError) as error:
            logging.error('Measurement failed (%s). Check connectivity, configuration and adapter.', type(error).__name__)
            if args.once:
                return 1
        if args.once:
            return 0
        time.sleep(config.INTERVAL)
if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except KeyboardInterrupt:
        pass
