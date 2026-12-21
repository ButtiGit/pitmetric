<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountSessionController extends Controller
{
    public function destroyBrowser(Request $request, string $deviceKey, AccountSessionService $sessions): RedirectResponse
    {
        $sessions->revokeBrowserSession($this->authenticatedUser($request), $deviceKey, $request->session()->getId());

        return to_route('security.edit')->with('device_status', __('Browser session disconnected.'));
    }

    public function destroyOtherBrowsers(Request $request, AccountSessionService $sessions): RedirectResponse
    {
        $sessions->revokeOtherBrowserSessions($this->authenticatedUser($request), $request->session()->getId());

        return to_route('security.edit')->with('device_status', __('Other browser sessions disconnected.'));
    }

    public function destroyMobile(Request $request, int $tokenId, AccountSessionService $sessions): RedirectResponse
    {
        $sessions->revokeMobileSession($this->authenticatedUser($request), $tokenId);

        return to_route('security.edit')->with('device_status', __('Mobile device disconnected.'));
    }

    public function destroyAllMobile(Request $request, AccountSessionService $sessions): RedirectResponse
    {
        $sessions->revokeAllMobileSessions($this->authenticatedUser($request));

        return to_route('security.edit')->with('device_status', __('All mobile devices disconnected.'));
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
