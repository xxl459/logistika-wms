<?php

return ['token' => env('SENSOR_API_TOKEN'), 'stale_seconds' => (int) env('SENSOR_STALE_SECONDS', 300)];
