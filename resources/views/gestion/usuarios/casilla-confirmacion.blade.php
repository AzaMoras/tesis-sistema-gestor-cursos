<div>
    <label for="confirmacion" class="panel-confirmacion">
        <input type="checkbox" id="confirmacion" name="confirmacion" value="1" required @error('confirmacion') aria-invalid="true" aria-describedby="confirmacion-error" @enderror>
        <span>{{ $texto }}</span>
    </label>
    @error('confirmacion')<p id="confirmacion-error" class="panel-error">{{ $message }}</p>@enderror
</div>
