{{-- Foto de la factura: cámara o galería. Se reduce en el teléfono antes de subirla. --}}
<fieldset x-data="receiptPicker" class="min-w-0">
    <legend class="label">Foto de la factura @unless($required ?? false)<span class="font-medium">(opcional)</span>@endunless</legend>
    <input type="file" name="receipt" x-ref="file" class="hidden" accept="image/*" tabindex="-1">
    <div class="grid grid-cols-2 gap-2">
        <label class="btn min-h-11 cursor-pointer border border-line bg-surface focus-within:ring-2 focus-within:ring-brand">
            <x-icon name="camera" class="size-4"/> Tomar foto
            <input type="file" class="sr-only" accept="image/*" capture="environment" @change="pick($event)">
        </label>
        <label class="btn min-h-11 cursor-pointer border border-line bg-surface focus-within:ring-2 focus-within:ring-brand">
            <x-icon name="image" class="size-4"/> Elegir imagen
            <input type="file" class="sr-only" accept="image/*" @change="pick($event)">
        </label>
    </div>
    <p x-show="busy" x-cloak class="mt-2 text-xs text-muted" role="status">Preparando la foto…</p>
    <div x-show="preview" x-cloak class="mt-2 flex items-center gap-3 rounded-xl bg-surface2 p-2">
        <img :src="preview" alt="Vista previa de la factura" class="size-20 rounded-lg object-cover">
        <p class="min-w-0 flex-1 text-xs font-bold text-muted">Foto lista para guardar</p>
        <button type="button" class="min-h-10 px-2 text-sm font-bold text-expense" @click="drop()">Quitar</button>
    </div>
</fieldset>
