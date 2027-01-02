<?php

namespace App\Http\Controllers;

use App\Models\GalleryAsset;
use App\Models\MobileAccessToken;
use App\Services\GalleryMediaStorage;
use App\Services\WorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class GalleryMediaController extends Controller
{
    public function show(Request $request, int $asset, WorkspaceContext $workspaces, GalleryMediaStorage $media): BinaryFileResponse
    {
        $tokenId = filter_var($request->query('token'), FILTER_VALIDATE_INT);
        abort_unless(is_int($tokenId) && $tokenId > 0, 403);

        $token = MobileAccessToken::query()
            ->with('user')
            ->whereKey($tokenId)
            ->whereNull('revoked_at')
            ->where('created_at', '>', now()->subDays(MobileAccessToken::LIFETIME_DAYS))
            ->first();

        abort_unless($token instanceof MobileAccessToken, 403);

        $user = $token->user;
        abort_unless($user->hasVerifiedEmail() && ($user->hasDatabaseAccess() || Gate::forUser($user)->allows('manage-updates')), 403);

        $record = GalleryAsset::query()->whereKey($asset)->where('user_id', $user->id)->firstOrFail();

        abort_unless($record->workspace_id !== null && $workspaces->role($user, $record->workspace_id) !== null, 403);

        $version = $request->query('version');
        abort_unless(is_string($version) && $record->path !== null && hash_equals(hash('sha256', $record->path), $version), 403);

        return $media->response($record);
    }
}
