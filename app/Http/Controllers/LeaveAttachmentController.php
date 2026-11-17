<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A leave request's attachment (usually a doctor's letter). Health data under UU PDP
 * Pasal 4(2)a: kept on the private disk and only HR can open it; viewers get 403.
 */
class LeaveAttachmentController extends Controller
{
    public function __invoke(LeaveRequest $leaveRequest): StreamedResponse
    {
        Gate::authorize('manage-hr');

        $path = $leaveRequest->attachment_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $leaveRequest->attachment_name ?: basename($path), [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
