<div class="inline-flex items-center gap-2 {{ $attributes->get('class') }}">
    {{ $additionalContentBefore ?? '' }}

    @if(!isset($hideOthers) || !$hideOthers)
    <details class="relative inline-block text-left" id="exportInOtherFormat" @isset($vIf)v-if="{{ $vIf }}"@endisset>
        <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 rounded-md bg-sky-600 px-3 py-2 text-sm font-medium text-white shadow-sm hover:bg-sky-700 {{ (isset($disableOthers) && $disableOthers) ? 'pointer-events-none opacity-50' : '' }}">
            {{ $exportOtherFormatTitle ?? 'Export In Other Format' }}
        </summary>
        <div class="absolute right-0 z-20 mt-1 w-40 origin-top-right rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5">
            @if(isset($excel))<a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 {{ isset($excel['disabled']) ? 'pointer-events-none opacity-50' : '' }}" @if(isset($target)) target="{{ $target }}" @endif href="{{ $excel['url'] ?? '#' }}" @isset($excel['onClick'])onclick="{{ $excel['onClick'] }}"@endisset>Excel</a>@endif
            @if(isset($csv))<a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 {{ isset($csv['disabled']) ? 'pointer-events-none opacity-50' : '' }}" @if(isset($target)) target="{{ $target }}" @endif href="{{ $csv['url'] ?? '#' }}" @isset($csv['onClick'])onclick="{{ $csv['onClick'] }}"@endisset>CSV</a>@endif
            @if(isset($txt))<a class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 {{ isset($txt['disabled']) ? 'pointer-events-none opacity-50' : '' }}" @if(isset($target)) target="{{ $target }}" @endif href="{{ $txt['url'] ?? '#' }}" @isset($txt['onClick'])onclick="{{ $txt['onClick'] }}"@endisset>TXT</a>@endif
        </div>
    </details>
    @endif

    @if((!isset($hidePdf) || !$hidePdf) && isset($pdfStream))
    <a id="printBtn" href="{{ $pdfStream['url'] ?? '#' }}" @if(isset($target)) target="{{ $target }}" @endif class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-3 py-2 text-sm font-medium text-white shadow-sm hover:bg-blue-700 {{ isset($pdfStream['disabled']) && $pdfStream['disabled'] ? 'pointer-events-none opacity-50' : '' }}" @isset($pdfStream['onClick'])onclick="{{ $pdfStream['onClick'] }}"@endisset @isset($vIf)v-if="{{ $vIf }}"@endisset>Print</a>
    @endif

    @if((!isset($hidePdf) || !$hidePdf) && isset($pdf))
    <a id="pdfExportBtn" href="{{ $pdf['url'] ?? '#' }}" @if(isset($target)) target="{{ $target }}" @endif class="inline-flex items-center gap-1.5 rounded-md bg-red-600 px-3 py-2 text-sm font-medium text-white shadow-sm hover:bg-red-700 {{ isset($pdf['disabled']) ? 'pointer-events-none opacity-50' : '' }}" @isset($pdf['onClick'])onclick="{{ $pdf['onClick'] }}"@endisset @isset($vIf)v-if="{{ $vIf }}"@endisset>PDF Export</a>
    @endif

    {{ $additionalContentAfter ?? '' }}
</div>
