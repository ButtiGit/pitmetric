<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AcknowledgeWorkspaceDraft
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $receipt = $request->input('_pm_draft_receipt');

        if ($response instanceof RedirectResponse
            && is_string($receipt)
            && preg_match('/\A[a-f0-9]{32}\z/', $receipt) === 1
            && in_array('status', $request->session()->get('_flash.new', []), true)
            && ! in_array('errors', $request->session()->get('_flash.new', []), true)
            && ! in_array('error', $request->session()->get('_flash.new', []), true)) {
            $request->session()->flash('pm_draft_receipt', $receipt);
        }

        return $response;
    }
}
