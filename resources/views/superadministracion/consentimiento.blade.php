@include('gestion.usuarios.casilla-confirmacion', ['texto' => $texto ?? 'Confirmo la operación indicada.'])

@unless (\App\Http\Middleware\ReautenticacionGlobalReciente::vigente(request()))
    <div>
        <label for="current_password">Contraseña actual</label>
        <input type="password" id="current_password" name="current_password" autocomplete="current-password" required maxlength="72"
            aria-describedby="confirmar-clave{{ $errors->has('current_password') ? ' confirmar-clave-error' : '' }}"
            @error('current_password') aria-invalid="true" @enderror>
        <p id="confirmar-clave" class="text-muted">La confirmación de contraseña tiene una vigencia de cinco minutos.</p>
        @error('current_password')<p id="confirmar-clave-error" class="panel-error">{{ $message }}</p>@enderror
    </div>
@endunless
