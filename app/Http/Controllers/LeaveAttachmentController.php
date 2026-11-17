<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A leave request's attachment (usually a doctor's letter). Health data under UU PDP
 * Pasal 4(2)a: kept on the private disk and only HR can open it.
 *
 * The permission is checked before the request is looked up, so a viewer gets 403 for every
 * number and can't find out which requests exist.
 */
class LeaveAttachmentController extends Controller
{
    public function __invoke(int $id): StreamedResponse
    {
        Gate::authorize('manage-hr');

        $leaveRequest = LeaveRequest::findOrFail($id);
        $path = $leaveRequest->attachment_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $leaveRequest->attachment_name ?: basename($path), [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
