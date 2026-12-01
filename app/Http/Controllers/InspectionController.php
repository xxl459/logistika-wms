<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\Inspection;
use App\Models\Shipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InspectionController extends Controller
{
    private function access(Request $request, Inspection $inspection, bool $write = false): void
    {
        abort_unless($request->user()->isAdministrator() || $inspection->user_id === $request->user()->id, 403);
        if ($write) {
            abort_unless($inspection->status === 'Draft', 403, 'Submitted inspections are immutable.');
        }
    }

    public function index(Request $request): View
    {
        $inspections = Inspection::with('inspector')->when($request->user()->isAdministrator(), fn ($q) => $q->withTrashed())->when(! $request->user()->isAdministrator(), fn ($q) => $q->where('user_id', $request->user()->id))->latest('id')->paginate(20);

        return view('inspections.index', compact('inspections'));
    }

    public function create(Request $request, string $type): View
    {
        abort_unless(in_array($type, ['receiving', 'pre-departure']), 404);

        return $this->form(new Inspection(['type' => $type, 'answers' => []]));
    }

    private function form(Inspection $inspection): View
    {
        return view('inspections.form', ['inspection' => $inspection, 'questions' => config('inspections.'.$inspection->type), 'records' => $inspection->type === 'receiving' ? Cargo::whereNotNull('received_at')->latest('id')->get() : Shipment::latest('id')->get()]);
    }

    public function edit(Request $request, Inspection $inspection): View
    {
        $this->access($request, $inspection, true);

        return $this->form($inspection);
    }

    public function show(Request $request, Inspection $inspection): View
    {
        $this->access($request, $inspection);
        $inspection->load('inspector', 'revisions');

        return view('inspections.show', ['inspection' => $inspection, 'questions' => config('inspections.'.$inspection->type)]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        abort_unless(in_array($type, ['receiving', 'pre-departure']), 404);

        return $this->save($request, new Inspection(['type' => $type, 'user_id' => $request->user()->id]));
    }

    public function update(Request $request, Inspection $inspection): RedirectResponse
    {
        return $this->save($request, $inspection);
    }

    private function save(Request $request, Inspection $inspection): RedirectResponse
    {
        DB::transaction(function () use ($request, &$inspection): void {
            if ($inspection->exists) {
                $inspection = Inspection::whereKey($inspection->id)->lockForUpdate()->firstOrFail();
                $this->access($request, $inspection, true);
            }
            $count = count(config('inspections.'.$inspection->type));
            $data = $request->validate(['record_id' => 'required|integer', 'action' => 'required|in:draft,submit', 'signature_name' => 'nullable|string|max:255', 'answers' => 'required|array|size:'.$count, 'answers.*.answer' => 'nullable|in:Yes,No', 'answers.*.remarks' => 'nullable|string|max:2000']);
            $field = $inspection->type === 'receiving' ? 'cargo_id' : 'shipment_id';
            $record = $inspection->type === 'receiving' ? Cargo::whereNotNull('received_at')->findOrFail($data['record_id']) : Shipment::findOrFail($data['record_id']);
            $answers = [];
            foreach (config('inspections.'.$inspection->type) as $i => $question) {
                $row = $data['answers'][$i] ?? [];
                $answer = $row['answer'] ?? null;
                $remarks = trim($row['remarks'] ?? '');
                if (($answer === 'No' && $remarks === '') || ($data['action'] === 'submit' && ! $answer)) {
                    throw ValidationException::withMessages(['answers.'.$i => 'Answer each submitted question and provide remarks for every No answer.']);
                }
                $answers[] = ['question' => $question, 'answer' => $answer, 'remarks' => $remarks];
            }
            $status = 'Draft';
            if ($data['action'] === 'submit') {
                if (empty(trim($data['signature_name'] ?? ''))) {
                    throw ValidationException::withMessages(['signature_name' => 'A signature name is required for submission.']);
                } $status = collect($answers)->contains('answer', 'No') ? 'Failed' : 'Approved';
            }
            $inspection->fill([$field => $record->id, 'answers' => $answers, 'signature_name' => $data['signature_name'] ?? null, 'status' => $status, 'submitted_at' => $status === 'Draft' ? null : now()])->save();
            $inspection->revisions()->create(['user_id' => $request->user()->id, 'action' => $data['action'], 'snapshot' => $inspection->toArray()]);
        }, 3);

        return redirect()->route('inspections.show', $inspection)->with('status', 'Inspection saved.');
    }

    public function destroy(Request $request, Inspection $inspection): RedirectResponse
    {
        DB::transaction(function () use ($request, $inspection): void {
            $inspection = Inspection::whereKey($inspection->id)->lockForUpdate()->firstOrFail();
            $this->access($request, $inspection);
            abort_unless($request->user()->isAdministrator() || $inspection->status === 'Draft', 403);
            $inspection->revisions()->create(['user_id' => $request->user()->id, 'action' => 'delete', 'snapshot' => $inspection->toArray()]);
            $inspection->delete();
        });

        return redirect()->route('inspections.index')->with('status','Inspection soft deleted; audit history retained.');
    }
}
