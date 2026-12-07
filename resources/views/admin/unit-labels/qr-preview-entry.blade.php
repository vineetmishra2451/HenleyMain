@php
    $record = $getRecord();
@endphp

<div class="flex flex-col items-center justify-center rounded-xl border border-gray-200 dark:border-gray-700 bg-white p-4 w-44">
    <div
        data-henley-qr="{{ $record->qrUrl() }}"
        class="w-36 h-36 bg-white"
    ></div>
    <span class="mt-2 font-mono text-xs font-bold tracking-wider text-gray-900">{{ $record->unit_code }}</span>
</div>

<script>
    if (window.HenleyUnitQr) {
        window.HenleyUnitQr.renderAll();
    }
</script>
