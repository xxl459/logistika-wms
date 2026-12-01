<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\Order;
use App\Models\RecordQrCode;
use App\Models\Shipment;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class QrController extends Controller
{
    private function record(string $type, int $id): Cargo|Order|Shipment
    {
        $class = match ($type) {
            'cargo' => Cargo::class,'orders' => Order::class,'shipments' => Shipment::class,default => abort(404)
        };

        return $class::findOrFail($id);
    }

    public function show(string $type, int $id): View
    {
        $record = $this->record($type, $id);
        $code = RecordQrCode::firstOrCreate(['record_type' => $type, 'record_id' => $id], ['token' => (string) Str::uuid()]);

        return view('qr.show', compact('record', 'code'));
    }

    public function image(Request $request, RecordQrCode $code): Response
    {
        $this->record($code->record_type, $code->record_id);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(300), new SvgImageBackEnd)))->writeString(route('qr.lookup', $code->token));

        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="warehouse-'.$code->token.'.svg"', 'Cache-Control' => 'private, no-store']);
    }

    public function lookup(string $token): RedirectResponse
    {
        abort_unless(Str::isUuid($token), 404);
        $code = RecordQrCode::where('token', $token)->firstOrFail();
        $record = $this->record($code->record_type, $code->record_id);

        return redirect()->route($code->record_type === 'shipments' ? 'orders.show' : $code->record_type.'.show', $record instanceof Shipment ? $record->order_id : $record->id);
    }

    public function scan(): View
    {
        return view('qr.scan');
    }

    public function resolve(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => 'required|string|max:2048']);
        $value = trim($data['code']);
        $base = str_replace('TOKEN', '', route('qr.lookup', 'TOKEN'));
        $token = str_starts_with($value, $base) ? substr($value, strlen($base)) : $value;
        if (! Str::isUuid($token) || ! RecordQrCode::where('token', $token)->exists()) {
            throw ValidationException::withMessages(['code' => 'Invalid or unknown warehouse QR code. Scan a code from this application or enter its identifier.']);
        }

        return $this->lookup($token);
    }
}
