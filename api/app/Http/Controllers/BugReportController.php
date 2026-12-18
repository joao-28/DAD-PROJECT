<?php

namespace App\Http\Controllers;

use App\Http\Resources\BugReportResource;
use App\Models\BugReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BugReportController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user() ?? Auth::guard('sanctum')->user();

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'email' => [$user === null ? 'required' : 'nullable', 'email', 'max:255'],
            'page_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $report = BugReport::query()->create([
            'user_id' => $user?->id,
            'email' => $data['email'] ?? $user?->email,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'page_url' => $data['page_url'] ?? null,
            'status' => 'open',
        ]);

        return BugReportResource::make($report->load('user'))
            ->response()
            ->setStatusCode(201);
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', BugReport::class);

        $query = BugReport::query()
            ->with('user')
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        return BugReportResource::collection($query->paginate(20));
    }

    public function update(Request $request, BugReport $bugReport)
    {
        Gate::authorize('update', $bugReport);

        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'triaged', 'resolved', 'closed'])],
        ]);

        $bugReport->update(['status' => $data['status']]);

        return BugReportResource::make($bugReport->load('user'));
    }
}
