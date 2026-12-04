<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class RegisterResponse implements RegisterResponseContract
{
    /**
     * Create an HTTP response that represents the object.
     *
     * @param  Request  $request
     * @return Response
     */
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 201);
        }

        if (! Features::canManagePasskeys()) {
            return redirect()->intended(Fortify::redirects('register'));
        }

        // The password was just set during registration, so it counts as
        // confirmed for the passkey enrollment routes.
        $request->session()->put('auth.password_confirmed_at', now()->unix());

        return redirect()->route('passkeys.setup');
    }
}
