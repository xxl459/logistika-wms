<?php

namespace App\Http\Controllers;

use App\Models\SensorMeasurement;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SensorController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $token = (string) config('sensors.token');
        abort_unless($token !== '' && hash_equals($token, (string) $request->bearerToken()), 401, 'Invalid sensor token.');
        $data = $request->validate(['device_id' => 'required|string|max:100|regex:/^[A-Za-z0-9._-]+$/D', 'temperature' => 'required|numeric|between:-100,150', 'humidity' => 'required|numeric|between:0,100', 'recorded_at' => 'required|date|before_or_equal:'.now()->addMinutes(5)->toIso8601String(), 'source' => 'required|in:simulated,physical']);
        $data['recorded_at'] = Carbon::parse($data['recorded_at'])->utc();
        $measurement = SensorMeasurement::create($data);

        return response()->json(['id' => $measurement->id, 'message' => 'Measurement stored.', 'data' => $measurement], 201);
    }

    public function index(Request $request): View
    {
        $request->validate(['device_id' => 'nullable|string|max:100']);
        $query = SensorMeasurement::when($request->filled('device_id'), fn ($q) => $q->where('device_id', $request->input('device_id')));
        $latest = (clone $query)->orderByDesc('recorded_at')->orderByDesc('id')->first();
        $chart = (clone $query)->orderByDesc('recorded_at')->orderByDesc('id')->limit(100)->get()->reverse()->values();

        return view('sensors.index', ['latest' => $latest, 'chart' => $chart, 'measurements' => (clone $query)->orderByDesc('recorded_at')->orderByDesc('id')->paginate(25)->withQueryString(), 'devices' => SensorMeasurement::select('device_id')->distinct()->orderBy('device_id')->pluck('device_id')]);
    }
}
