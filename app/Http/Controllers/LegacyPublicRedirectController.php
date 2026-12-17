<?php

namespace App\Http\Controllers;

use App\Models\Update;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LegacyPublicRedirectController extends Controller
{
    public function home(): RedirectResponse
    {
        return $this->localized('home');
    }

    public function about(): RedirectResponse
    {
        return $this->localized('about');
    }

    public function app(): RedirectResponse
    {
        return $this->localized('app');
    }

    public function cookies(): RedirectResponse
    {
        return $this->localized('cookies');
    }

    public function updates(Request $request): RedirectResponse
    {
        $page = $request->integer('page');

        return $this->localized('updates.index', $page > 1 ? ['page' => $page] : []);
    }

    public function show(Update $update): RedirectResponse
    {
        return $this->localized('updates.show', ['update' => $update]);
    }

    /**
     * @param  array<string, int|Update>  $parameters
     */
    private function localized(string $routeName, array $parameters = []): RedirectResponse
    {
        $locale = request()->cookie('pitmetric_locale') === 'it' ? 'it' : 'en';

        return redirect()->route('localized.'.$routeName, ['locale' => $locale] + $parameters, $locale === 'en' ? 301 : 302)
            ->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'Cookie');
    }
}
