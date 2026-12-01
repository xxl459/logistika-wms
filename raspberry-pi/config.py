"""Configuration for a standard-library-only sensor sender."""
import os
from pathlib import Path
for line in Path(__file__).with_name('.env').read_text().splitlines() if Path(__file__).with_name('.env').exists() else []:
    if line.strip() and not line.lstrip().startswith('#') and '=' in line:
        key, value = line.split('=', 1)
        os.environ.setdefault(key.strip(), value.strip().strip('"').strip("'"))
API_URL = os.getenv('SENSOR_API_URL', 'http://localhost:8000/api/sensors/measurements')
API_TOKEN = os.getenv('SENSOR_API_TOKEN', '')
DEVICE_ID = os.getenv('SENSOR_DEVICE_ID', 'rpi-01')
MODE = os.getenv('SENSOR_MODE', 'simulation')
ADAPTER = os.getenv('SENSOR_ADAPTER', '')
INTERVAL = float(os.getenv('SENSOR_INTERVAL', '60'))
TIMEOUT = float(os.getenv('SENSOR_TIMEOUT', '10'))
