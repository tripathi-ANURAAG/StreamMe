@props(['value' => ''])
<label>Handle
    <span class="handle-input"><span aria-hidden="true">@</span><input name="handle" maxlength="41" value="{{ old('handle', $value) }}" autocomplete="off" required aria-describedby="handle-note"></span>
    <small id="handle-note">Use 3–40 letters, numbers, underscores or hyphens. Avoid a leading hyphen.</small>
</label>
