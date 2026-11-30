<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LogoutResponse implements LogoutResponseContract
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        // "Salir" on a public page leaves the owner on that same page, now as a customer.
        $back = $request->input('return_to');

        if (is_string($back) && self::isLocalPath($back)) {
            return redirect()->to($back);
        }

        return Inertia::location(route('home'));
    }

    private static function isLocalPath(string $path): bool
    {
        return preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $path) === 1;
    }
}
