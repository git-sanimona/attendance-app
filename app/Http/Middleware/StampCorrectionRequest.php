<?php

namespace App\Http\Middleware;

use App\Models\Application;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StampCorrectionRequest
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($request->user()->isAdmin()) {

            $applications = Application::with(['user', 'attendanceRecord'])
                ->latest()
                ->get();

            return response()->view('admin.admin-application-list', compact('user', 'applications'));
        }

        return $next($request);
    }
}
