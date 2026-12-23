<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Services\AnnouncementAudience;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** The announcements inbox every user sees: published announcements + read tracking. */
class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $readIds = AnnouncementRead::query()->where('user_id', $user->id)->pluck('announcement_id');
        // D40 bug fix: only announcements addressed to the caller, never hidden ones. Kinds filter in
        // SQL; legacy rows (old JSON audiences) are checked one by one on the page.
        $kinds = AnnouncementAudience::kindsOf($user);
        $rows = Announcement::query()->whereNotNull('published_at')->whereNull('hidden_at')->with('author:id,name')
            ->where(fn ($q) => $q->whereIn('audience_kind', [...$kinds, 'legacy'])->orWhere('author_id', $user->id))
            ->orderByDesc('published_at')->paginate(25);
        $rows->setCollection($rows->getCollection()->filter(fn (Announcement $a) => AnnouncementAudience::isAddressedTo($user, $a, $kinds))->values()->map(fn (Announcement $a) => [
            'id' => $a->id,
            'title' => $a->title,
            'body' => $a->body,
            'author' => $a->author?->name,
            'published_at' => $a->published_at?->toIso8601String(),
            'read' => $readIds->contains($a->id),
            'has_attachment' => $a->attachment_path !== null,
            'edited_at' => $a->edited_at?->toIso8601String(),
        ]));

        return response()->json($rows);
    }

    public function read(Request $request, Announcement $announcement): JsonResponse
    {
        abort_unless($this->visibleTo($request, $announcement), 404);
        AnnouncementRead::query()->firstOrCreate([
            'conference_id' => $request->user()->conference_id,
            'announcement_id' => $announcement->id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['ok' => true]);
    }

    public function attachment(Request $request, Announcement $announcement)
    {
        abort_unless($this->visibleTo($request, $announcement), 404);
        abort_unless($announcement->attachment_path && Storage::disk('local')->exists($announcement->attachment_path), 404);

        return Storage::disk('local')->response($announcement->attachment_path);
    }

    /** Published (or the caller's own draft), not hidden, and addressed to the caller — the inbox rule. */
    private function visibleTo(Request $request, Announcement $announcement): bool
    {
        $user = $request->user();

        return $announcement->hidden_at === null
            && ($announcement->published_at !== null || $announcement->author_id === $user->id)
            && AnnouncementAudience::isAddressedTo($user, $announcement);
    }
}
