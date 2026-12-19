<fieldset class="td-appearance">
    <legend class="sr-only">Appearance</legend>
    @foreach (['system' => 'System', 'light' => 'Light', 'dark' => 'Dark'] as $value => $label)
        <label>
            <input type="radio" name="appearance" value="{{ $value }}" class="sr-only">
            <span>{{ $label }}</span>
        </label>
    @endforeach
</fieldset>
