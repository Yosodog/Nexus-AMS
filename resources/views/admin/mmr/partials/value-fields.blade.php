<div>
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <span class="font-semibold">{{ $title }}</span>
        <span class="badge badge-ghost">{{ $badge }}</span>
    </div>
    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @foreach($fields as $field)
            <label class="block space-y-2">
                <span class="text-sm font-medium capitalize">{{ $field }}</span>
                <input type="number" name="{{ $inputName }}[{{ $field }}]" value="{{ old("{$inputName}.{$field}") }}" class="input w-full @error("{$inputName}.{$field}") input-error @enderror" min="0" inputmode="numeric" placeholder="{{ $placeholder }}" data-mmr-value="{{ $field }}">
                @error("{$inputName}.{$field}")
                    <span class="text-xs text-error">{{ $message }}</span>
                @enderror
            </label>
        @endforeach
    </div>
</div>
