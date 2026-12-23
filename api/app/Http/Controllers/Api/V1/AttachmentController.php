<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Models\Submission;
use App\Services\GivingAccess;
use App\Services\ReportScope;
use App\Services\SectionVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photo/file attachments on draft reports (spec: "optional photo of a stamped page"). */
class AttachmentController extends Controller
{
    /** Max upload size in KB (spec: photos compressed on-device to ~1MB, hard cap 5MB). */
    private const MAX_KB = 5120;

    public function store(Request $request, Submission $submission): JsonResponse
    {
        abort_unless(ReportScope::canFillSubmission($request->user(), $submission), 403);
        abort_unless(in_array($submission->status, ['draft', 'returned'], true), 422, 'Attachments can only be added to an open draft.');

        $data = $request->validate([
            'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:'.self::MAX_KB],
            'field_key' => ['required', 'string', 'max:128'],
        ]);

        $file = $data['file'];
        $path = 'attachments/'.$submission->id.'/'.Str::uuid().'.'.$file->getClientOriginalExtension();
        Storage::put($path, $file->getContent());

        $attachment = Attachment::create([
            'submission_id' => $submission->id,
            'field_key' => $data['field_key'],
            'path' => $path,
            'mime' => $file->getMimeType() ?: $file->getClientMimeType(),
            'size' => $file->getSize(),
            'checksum' => hash_file('sha256', $file->getRealPath()),
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json(['attachment' => $this->present($attachment)], 201);
    }

    public function show(Request $request, Attachment $attachment): StreamedResponse
    {
        $submission = $attachment->submission;
        $user = $request->user();
        abort_unless($submission && ReportScope::canView($user, $submission), 403);
        // Routing and giving apply to files as to answers (D2, D68).
        abort_unless(SectionVisibility::canSeeAttachment($user, $submission, (string) $attachment->field_key), 403);
        abort_unless(Storage::exists($attachment->path), 404);
        if (SectionVisibility::attachmentShowsGiving($submission, (string) $attachment->field_key)) {
            GivingAccess::record($user, $submission, 'attachment');
        }

        return Storage::download($attachment->path, basename($attachment->path), [
            'Content-Type' => $attachment->mime,
        ]);
    }

    public function destroy(Request $request, Attachment $attachment): JsonResponse
    {
        $submission = $attachment->submission;
        abort_unless($submission && ReportScope::canFillSubmission($request->user(), $submission), 403);
        abort_unless(in_array($submission->status, ['draft', 'returned'], true), 422, 'Attachments can only be removed from an open draft.');

        Storage::delete($attachment->path);
        $attachment->delete();

        return response()->json(['deleted' => true]);
    }

    private function present(Attachment $a): array
    {
        return [
            'id' => $a->id,
            'field_key' => $a->field_key,
            'mime' => $a->mime,
            'size' => $a->size,
            'checksum' => $a->checksum,
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
