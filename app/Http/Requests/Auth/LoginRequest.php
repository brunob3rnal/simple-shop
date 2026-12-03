<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

class LoginRequest extends FortifyLoginRequest
{
    /**
     * Email o contraseña vacíos dan el mismo texto que los datos incorrectos
     * (`auth.failed`) y siempre debajo del campo de email, no cada uno en su campo.
     *
     * @throws ValidationException
     */
    protected function failedValidation(Validator $validator): void
    {
        throw ValidationException::withMessages([
            Fortify::username() => [trans('auth.failed')],
        ]);
    }
}
